<?php
declare(strict_types=1);


namespace app\home\user;

use app\common\controllers\BaseUser;
use app\model\user\UserInfo;
use app\model\user\UserLoginLog;
use happy\admin\libs\Forms;
use happy\admin\libs\helper\EventHelper;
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
