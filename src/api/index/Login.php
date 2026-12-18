<?php


namespace app\api\index;

use app\common\controllers\BaseApi;
use app\model\user\UserInfo;
use app\model\user\UserOauth;
use happy\admin\libs\Exception\LibsException;
use happy\admin\libs\helper\CodeHelper;
use happy\admin\libs\helper\EventHelper;
use happy\admin\libs\jwt\Jwt;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\oauth\OAuth;

class Login extends BaseApi
{
    protected Jwt $jwt;

    /**
     * 账号密码登录
     * @return void
     */
    public function index(): void
    {
        if (request()->isPost()) {
            $data = $this->request->post();
            try {
                $this->validate($data, [
                    'username' => 'require',
                    'password' => 'require',
                ], [
                    'username.require' => '用户名不能为空',
                    'password.require' => '密码不能为空',
                ]);
            } catch (\Exception $e) {
                $this->json([], 500, $e->getMessage());
            }
            $user = UserInfo::where('username', $data['username'])->findOrEmpty();
            if ($user->isEmpty()) {
                $this->json([], 500, '账号或密码错误');
            }
            if (!password_verify($data['password'], $user->password)) {
                $this->json([], 500, '账号或密码错误');
            }
            $save_data = [
                'id' => $user['id'],
                'last_time' => time(),
                'last_ip' => $this->request->ip(),
            ];
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                // 如果是这样，则创建新散列，替换旧散列
                $save_data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
            }
            $user->inc('login_num')->save($save_data);
            $user_data = $user->hidden(['password'])->toArray();
            EventHelper::instance()->listen('UserLogin', $user_data);
            $this->resToken($user);
        }
    }

    /**
     * @param UserInfo $user
     * @return void
     */
    private function resToken(UserInfo $user): void
    {
        try {
            $token = $this->jwt->issue($user->toArray(), 'default');
            $data = [
                'token' => $token,
                'expires_in' => $this->jwt->ttl($token),
                'user' => $user->hidden(['password'])->toArray(),
            ];
            $this->json($data);
        } catch (\Throwable $e) {
            $this->json(['msg' => $e->getMessage()], 500);
        }
    }

    /**
     * 微信小程序登录
     * @return void
     * @throws LibsException
     * @throws \Throwable
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function wxxcx(): void
    {
        $code = $this->request->post('code');
        if (empty($code)) {
            $this->json([], 500, 'code 不能为空');
        }
        $appid = sys_config('oauth_wxxcx_appid');
        $secret = sys_config('oauth_wxxcx_appsecret');
        $wx_user_info = (new OAuth('wechat_mini', [
            'appid' => $appid,
            'secret' => $secret]))
            ->getUserInfo($code);
        $user_oauth = new UserOauth();
        $uid = $user_oauth->where(['type' => 'wxxcx', 'openid' => $wx_user_info['openid']])->value('uid');
        if (!empty($uid)) {  //包含uid 则说明已创建用户
            $user = (new \app\model\user\UserInfo)->findOrEmpty($uid);
            $user->inc('login_num')->save(['last_time' => time(), 'last_ip' => $this->request->ip()]);
            $user_data = $user->hidden(['password'])->toArray();
            EventHelper::instance()->listen('UserLogin', $user_data);
        } else {//不包含则自动新建用户
            $user = $this->wxxcx_reg($wx_user_info);
            $user_data = $user->hidden(['password'])->toArray();
            EventHelper::instance()->listen('UserRegister', $user_data);
        }
        $this->resToken($user);
    }

    /**
     * @param array $wx_user_info
     * @return UserInfo
     * @throws LibsException
     */
    private function wxxcx_reg(array $wx_user_info): UserInfo
    {
        $user = new UserInfo();
        $user->username = 'wxxcx' . CodeHelper::randomString(4) . CodeHelper::randomString(4);
        $user->password = password_hash(md5(CodeHelper::randomString(8)), PASSWORD_DEFAULT);
        $user->nickname = $wx_user_info['nickname'] ?: '微信用户' . CodeHelper::randomString(6);
        $user->avatar = '';
        $user->last_ip = $this->request->ip();
        $user->last_time = time();
        $user->mobile = null;
        $user->save();
        UserOauth::create([
            'uid' => $user->id,
            'type' => 'wxxcx',
            'openid' => $wx_user_info['openid'],
            'unionid' => (string)($wx_user_info['unionid'] ?? ''),
            'nickname' => mb_substr(trim((string)($wx_user_info['nickname'] ?? '')), 0, 64),
            'avatar' => mb_substr((string)($wx_user_info['avatar'] ?? ''), 0, 500),
        ]);
        return $user;
    }

    protected function initialize(): void
    {
        $this->jwt = new Jwt();
        parent::initialize(); // TODO: Change the autogenerated stub
    }
}
