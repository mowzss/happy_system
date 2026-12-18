<?php
declare(strict_types=1);


namespace app\home\index;

use app\common\controllers\BaseHome;
use app\model\user\UserInfo;
use happy\admin\libs\helper\CodeHelper;
use happy\admin\libs\helper\EventHelper;
use happy\admin\libs\helper\SmsHelper;
use think\captcha\facade\Captcha;
use think\exception\ValidateException;

class Reg extends BaseHome
{
    /**
     * 注册开关配置名
     */
    private const CFG_REG = 'is_reg';

    /**
     * 注册短信验证码开关配置名
     */
    private const CFG_REG_SMS = 'is_reg_sms_code';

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
            return $this->fetch('', [
                'reg_closed' => true,
                'reg_sms_code' => 0,
                'sms_send_url' => (string)urls('index/reg/sendSms'),
            ]);
        }

        if ($this->request->isPost()) {
            $this->submit();
        }

        return $this->fetch('', [
            'reg_closed' => false,
            'captcha_url' => urls('index/reg/captcha'),
            'reg_sms_code' => (int)sys_config(self::CFG_REG_SMS, '0'),
            'sms_send_url' => (string)urls('index/reg/sendSms'),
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
     * 发送注册短信验证码
     *
     * 验证码由阿里云生成并核验，本站只保存"已给哪个手机号发送过"的会话标记，
     * 用于防止跨手机号复用验证码；不保存验证码明文。
     *
     * @return void
     */
    public function sendSms(): void
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式不正确');
        }
        if ((int)sys_config(self::CFG_REG, '0') !== 1) {
            $this->error('注册暂未开放');
        }
        if ((int)sys_config(self::CFG_REG_SMS, '0') !== 1) {
            $this->error('注册短信验证码未开启');
        }

        $mobile = trim((string)$this->request->post('mobile', ''));
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            $this->error('手机号码格式错误');
        }
        if (!UserInfo::where('mobile', $mobile)->findOrEmpty()->isEmpty()) {
            $this->error('该手机号已注册，请直接登录');
        }

        $last_time = (int)$this->app->session->get('reg_sms_last_time', 0);
        if ($last_time > 0 && time() - $last_time < 60) {
            $this->error('发送过于频繁，请 60 秒后重试');
        }

        $result = SmsHelper::instance()->send($mobile);
        if (empty($result['success'])) {
            $this->error((string)($result['msg'] ?? '验证码发送失败'));
        }

        $this->app->session->set('reg_sms_mobile', $mobile);
        $this->app->session->set('reg_sms_last_time', time());
        $this->success('验证码已发送');
    }

    /**
     * 处理注册提交
     * @return void
     */
    protected function submit(): void
    {
        $data = $this->request->post();
        $sms_enabled = (int)sys_config(self::CFG_REG_SMS, '0') === 1;

        $rules = [
            'mobile' => 'require',
            'password' => 'require|length:6,32',
            'confirm' => 'require|confirm:password',
            'captcha' => 'require|captcha',
        ];
        $messages = [
            'mobile.require' => '请输入手机号',
            'password.require' => '请输入密码',
            'password.length' => '密码长度需在 6-32 位之间',
            'confirm.require' => '请再次输入密码',
            'confirm.confirm' => '两次输入的密码不一致',
            'captcha.require' => '请输入验证码',
            'captcha.captcha' => '验证码错误',
        ];
        if ($sms_enabled) {
            $rules['sms_code'] = 'require';
            $messages['sms_code.require'] = '请输入短信验证码';
        }

        try {
            $this->validate($data, $rules, $messages);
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

        // 短信核验：会话绑定的手机号必须与提交手机号一致，核验成功后会话标记作废
        $mobile_verified = false;
        if ($sms_enabled) {
            if (hash_equals((string)$this->app->session->get('reg_sms_mobile', ''), $mobile) === false) {
                $this->error('请先获取短信验证码');
            }
            $result = SmsHelper::instance()->verify($mobile, (string)$data['sms_code']);
            if (empty($result['success'])) {
                $this->error((string)($result['msg'] ?? '验证码错误或已失效'));
            }
            $mobile_verified = true;
            $this->app->session->delete('reg_sms_mobile');
            $this->app->session->delete('reg_sms_last_time');
        }

        // 用户名随机生成，绝不与手机号一致（用户名会在部分场景对外展示）
        $username = $this->buildUsername();

        // 前端提交 md5(明文)，与后台登录/install 约定一致：password_hash(md5串)
        $password_hash = password_hash((string)$data['password'], PASSWORD_DEFAULT);

        $user = new UserInfo();
        $user->username = $username;
        $user->password = $password_hash;
        $user->mobile = $mobile;
        $user->mobile_verified = $mobile_verified ? 1 : 0;
        $user->mobile_verified_at = $mobile_verified ? time() : null;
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
