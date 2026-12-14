<?php
declare(strict_types=1);


namespace app\home\index;

use app\model\user\UserInfo;
use app\common\controllers\BaseHome;
use happy\admin\libs\helper\CodeHelper;
use happy\admin\libs\helper\EventHelper;
use think\captcha\facade\Captcha;
use think\exception\ValidateException;

class Reg extends BaseHome
{
    /**
     * 注册开关配置名
     */
    private const CFG_REG = 'is_reg';

    /**
     * 注册
     * @return string
     */
    public function index(): string
    {
        // 注册未开放时不接受提交，页面给出提示
        if ((int)sys_config(self::CFG_REG, '0') !== 1) {
            if ($this->request->isPost()) {
                $this->error('注册暂未开放');
            }
            return $this->fetch('', ['reg_closed' => true]);
        }

        if ($this->request->isPost()) {
            $this->submit();
        }

        return $this->fetch('', [
            'reg_closed'  => false,
            'captcha_url' => urls('index/reg/captcha'),
        ]);
    }

    /**
     * 图形验证码
     * think-captcha 依赖 session，站点已在 happy-libs Service::boot 注册 SessionInit 中间件
     * @return \think\Response
     */
    public function captcha()
    {
        return Captcha::create();
    }

    /**
     * 处理注册提交
     * @return void
     */
    protected function submit(): void
    {
        $data = $this->request->post();

        try {
            $this->validate($data, [
                'mobile'   => 'require',
                'password' => 'require|length:6,32',
                'confirm'  => 'require|confirm:password',
                'captcha'  => 'require|captcha',
            ], [
                'mobile.require'    => '请输入手机号',
                'password.require'  => '请输入密码',
                'password.length'   => '密码长度需在 6-32 位之间',
                'confirm.require'   => '请再次输入密码',
                'confirm.confirm'   => '两次输入的密码不一致',
                'captcha.require'   => '请输入验证码',
                'captcha.captcha'   => '验证码错误',
            ]);
        } catch (ValidateException $e) {
            $this->error($e->getError());
        }

        $mobile = trim((string)$data['mobile']);
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            $this->error('手机号码格式错误');
        }

        // 手机号唯一校验
        if (!UserInfo::where('mobile', $mobile)->findOrEmpty()->isEmpty()) {
            $this->error('该手机号已注册，请直接登录');
        }

        // 用户名随机生成，绝不与手机号一致（用户名会在部分场景对外展示）
        $username = $this->buildUsername();

        // 前端提交 md5(明文)，与后台登录/install 约定一致：password_hash(md5串)
        $password_hash = password_hash((string)$data['password'], PASSWORD_DEFAULT);

        $user = new UserInfo();
        $user->username = $username;
        $user->password = $password_hash;
        $user->mobile = $mobile;
        // 昵称同样不暴露手机号
        $user->nickname = '用户' . substr($username, -6);
        $user->group_id = 1;
        $user->auth_id = 0;
        $user->status = 1;
        $user->login_num = 0;
        $user->last_time = time();
        $user->last_ip = $this->request->ip();
        $user->save();

        // 自动登录：与 Login::loginSuccess 保持一致的会话与事件
        $user_data = $user->hidden(['password'])->toArray();
        $this->app->session->set('user', $user_data);
        EventHelper::instance()->listen('UserRegister', $user_data);

        $this->success('注册成功', [], (string)urls('index/index'));
    }

    /**
     * 生成不重复的随机用户名（与手机号无关，避免对外暴露手机号）
     * @return string
     */
    private function buildUsername(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $username = 'u' . CodeHelper::randomString(12);
            if (UserInfo::where('username', $username)->count() === 0) {
                return $username;
            }
        }
        // 兜底：加时间戳，几乎不可能冲突
        return 'u' . time() . CodeHelper::randomString(10);
    }
}
