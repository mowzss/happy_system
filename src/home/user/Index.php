<?php
declare(strict_types=1);


namespace app\home\user;

use app\common\controllers\BaseUser;
use app\model\user\UserInfo;
use app\model\user\UserLoginLog;
use app\model\user\UserOauth;
use happy\admin\libs\Forms;
use happy\admin\libs\helper\EventHelper;
use happy\admin\libs\helper\SmsHelper;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\Exception;

class Index extends BaseUser
{
    /**
     * 用户中心首页
     * @return string
     */
    public function index(): string
    {
        return $this->fetch();
    }
    
    /**
     * 默认页
     * @return string
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function main(): string
    {
        $this->assign('login_log', UserLoginLog::where('uid', $this->user['id'])->limit(20)->order('id desc')->select());
        return $this->fetch();
    }
    
    /**
     * @param string $uid
     * @return string
     */
    public function home(string $uid = ''): string
    {
        return $this->fetch();
    }
    
    /**
     * 修改密码
     * @return string
     */
    public function pass(): string
    {
        if ($this->request->isPost()) {
            $password = (string)$this->request->post('password', '');
            $newPassword = (string)$this->request->post('new_password', '');
            $confirmPassword = (string)$this->request->post('new_password1', '');

            // 前端已按全站约定提交 md5(明文)，这里只接受 32 位 md5 串
            if (!preg_match('/^[a-f0-9]{32}$/i', $password)
                || !preg_match('/^[a-f0-9]{32}$/i', $newPassword)
                || !preg_match('/^[a-f0-9]{32}$/i', $confirmPassword)) {
                $this->error('密码格式不正确');
            }
            if ($newPassword !== $confirmPassword) {
                $this->error('两次输入的新密码不一致');
            }

            $user = UserInfo::findOrEmpty($this->user['id']);
            if ($user->isEmpty()) {
                $this->error('用户不存在');
            }
            if (!password_verify($password, $user->password)) {
                $this->error('原密码不正确');
            }

            $user->password = password_hash($newPassword, PASSWORD_DEFAULT);
            $user->save();
            $this->success('密码修改成功');
        }
        return $this->fetch();
    }
    
    /**
     * 修改资料
     * @return string
     * @throws Exception
     */
    public function profile(): string
    {
        if ($this->request->isPost()) {
            $data = $this->request->post();
            // 获取配置文件中的表单字段名
            $formFields = array_column($this->getProfileForms(), 'name');
            // 过滤$data，使其只保留$formFields中存在的键
            $updata = array_intersect_key($data, array_flip($formFields));
            if (empty($updata['birthday'])) {
                unset($updata['birthday']);
            }
            UserInfo::where('id', $this->user['id'])->update($updata);
            $this->app->session->set('user', (new \app\model\user\UserInfo())->findOrEmpty($this->user['id'])->toArray());
            $this->success('资料更新成功');
        }
        $this->assign(['forms_html' => Forms::instance()->setValue($this->user)->render($this->getProfileForms(), 'form_user', 'code')]);
        return $this->fetch();
    }


    /**
     * 第三方账号管理：展示已绑定平台与可绑定入口
     * @return string
     */
    public function oauth(): string
    {
        $platforms = \app\home\index\Login::platforms();
        $binds = UserOauth::where('uid', $this->user['id'])->select()->toArray();
        $bound = [];
        foreach ($binds as $bind) {
            $bound[$bind['type']] = $bind;
        }

        $list = [];
        foreach ($platforms as $type => $platform) {
            if (empty($platform['web'])) {
                continue;
            }
            $keys = array_values($platform['keys'] ?? []);
            $enabled = true;
            foreach ($keys as $config_name) {
                if (trim((string)sys_config($config_name, '')) === '') {
                    $enabled = false;
                    break;
                }
            }
            $item = [
                'type' => $type,
                'name' => $platform['name'],
                'enabled' => $enabled ? 1 : 0,
                'bound' => isset($bound[$type]) ? 1 : 0,
                'nickname' => $bound[$type]['nickname'] ?? '',
                'bind_url' => urls('index/login/bind', ['type' => $type]),
                'unbind_url' => urls('user/index/unbind', ['type' => $type]),
            ];
            $list[] = $item;
        }
        $this->assign('oauth_list', $list);
        return $this->fetch();
    }

    /**
     * 解绑第三方账号
     * @return void
     */
    public function unbind(): void
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式不正确', '', urls('user/index/oauth'));
        }
        $type = strtolower(trim((string)$this->request->param('type', '')));
        $platforms = \app\home\index\Login::platforms();
        if (!isset($platforms[$type])) {
            $this->error('不支持的绑定方式', '', urls('user/index/oauth'));
        }
        UserOauth::where(['uid' => $this->user['id'], 'type' => $type])->delete();
        $this->success('已解除绑定', [], urls('user/index/oauth'));
    }

    /**
     * 认证手机号：面向非手机号注册（如第三方登录）或未完成短信核验的账号补充手机号并核验
     * @return string
     */
    public function mobile(): string
    {
        $row = UserInfo::where('id', (int)$this->user['id'])
            ->field('mobile,mobile_verified,mobile_verified_at')->find();
        $mobile = (string)($row['mobile'] ?? '');
        $verified = $mobile !== '' && (int)($row['mobile_verified'] ?? 0) === 1;

        if ($this->request->isPost()) {
            if ($verified) {
                $this->error('当前账号已完成手机号认证');
            }
            $this->verifyMobile($mobile);
        }

        $this->assign([
            'mobile'             => $mobile,
            'mobile_mask'        => $mobile !== '' ? substr($mobile, 0, 3) . '****' . substr($mobile, -4) : '',
            'mobile_verified'    => $verified ? 1 : 0,
            'mobile_verified_at' => (int)($row['mobile_verified_at'] ?? 0),
            'sms_send_url'       => (string)urls('user/index/sendMobileSms'),
        ]);
        return $this->fetch();
    }

    /**
     * 发送手机号认证短信验证码（仅 POST + AJAX）
     * 验证码由阿里云生成与核验，本站会话仅绑定发送过的手机号，不保存验证码明文。
     * @return void
     */
    public function sendMobileSms(): void
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式不正确');
        }
        $row = UserInfo::where('id', (int)$this->user['id'])->field('mobile,mobile_verified')->find();
        $boundMobile = (string)($row['mobile'] ?? '');
        if ($boundMobile !== '' && (int)($row['mobile_verified'] ?? 0) === 1) {
            $this->error('当前账号已完成手机号认证');
        }

        $input = trim((string)$this->request->post('mobile', ''));
        // 已绑定手机号时一律以数据库值为准，忽略前端传入（脱敏展示值不可回传）
        $mobile = $boundMobile !== '' ? $boundMobile : $input;
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            $this->error('手机号码格式错误');
        }
        if (!UserInfo::where('mobile', $mobile)->where('id', '<>', (int)$this->user['id'])->findOrEmpty()->isEmpty()) {
            $this->error('该手机号已被其他账号绑定');
        }

        $lastTime = (int)$this->app->session->get('uc_mobile_sms_last_time', 0);
        if ($lastTime > 0 && time() - $lastTime < 60) {
            $this->error('发送过于频繁，请 60 秒后重试');
        }

        $result = SmsHelper::instance()->send($mobile);
        if (empty($result['success'])) {
            $this->error((string)($result['msg'] ?? '验证码发送失败'));
        }

        $this->app->session->set('uc_mobile_sms_mobile', $mobile);
        $this->app->session->set('uc_mobile_sms_last_time', time());
        $this->success('验证码已发送');
    }

    /**
     * 核验短信验证码并写入手机号认证状态
     * @param string $boundMobile 账号已绑定手机号（为空时允许本次提交新手机号）
     * @return void
     */
    private function verifyMobile(string $boundMobile): void
    {
        $mobile = $boundMobile !== '' ? $boundMobile : trim((string)$this->request->post('mobile', ''));
        $code = trim((string)$this->request->post('sms_code', ''));
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            $this->error('请输入正确的手机号');
        }
        if ($code === '') {
            $this->error('请输入短信验证码');
        }
        if (hash_equals((string)$this->app->session->get('uc_mobile_sms_mobile', ''), $mobile) === false) {
            $this->error('请先获取短信验证码');
        }
        if (!UserInfo::where('mobile', $mobile)->where('id', '<>', (int)$this->user['id'])->findOrEmpty()->isEmpty()) {
            $this->error('该手机号已被其他账号绑定');
        }

        $result = SmsHelper::instance()->verify($mobile, $code);
        if (empty($result['success'])) {
            $this->error((string)($result['msg'] ?? '验证码错误或已失效'));
        }

        UserInfo::where('id', (int)$this->user['id'])->update([
            'mobile'             => $mobile,
            'mobile_verified'    => 1,
            'mobile_verified_at' => time(),
        ]);
        $this->app->session->set('user', UserInfo::findOrEmpty((int)$this->user['id'])->hidden(['password'])->toArray());
        $this->app->session->delete('uc_mobile_sms_mobile');
        $this->app->session->delete('uc_mobile_sms_last_time');
        $this->success('手机号认证成功');
    }

    /**
     * 安全退出
     * 登录态由 session('user') 决定，UserToken Cookie 仅为 CDN 缓存标记（Base::initialize 会自动补写），
     * 因此必须同时清除 session 与 Cookie，否则退出后仍被判定为登录。
     * @return void
     */
    public function logout(): void
    {
        $user_data = $this->user ?: [];
        $this->app->session->delete('user');
        if ($this->app->cookie->has('UserToken')) {
            $this->app->cookie->delete('UserToken');
        }
        EventHelper::instance()->listen('UserLogout', $user_data);
        $this->success('您已安全退出', [], urls('index/index/index'));
    }

    /**
     * @return array
     */
    protected function getProfileForms(): array
    {
        return [
            [
                'type' => 'text',
                'name' => 'nickname',
                'label' => '昵称',
            ], [
                'type' => 'image',
                'name' => 'avatar',
                'label' => '头像',
            ], [
                'type' => 'radio',
                'name' => 'sex',
                'label' => '性别',
                'options' => [
                    1 => '男',
                    2 => '女',
                ],
            ], [
                'type' => 'date',
                'name' => 'birthday',
                'label' => '生日',
            ], [
                'type' => 'textarea',
                'name' => 'describe',
                'label' => '签名',
            ],
        ];
    }
}
