<?php
declare(strict_types=1);


namespace app\home\index;

use app\common\controllers\BaseHome;
use app\model\user\UserInfo;
use app\model\user\UserOauth;
use happy\admin\libs\helper\CodeHelper;
use happy\admin\libs\helper\EventHelper;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\oauth\OAuth;

class Login extends BaseHome
{
    /**
     * 第三方登录平台注册表
     *
     * 新增一个平台的步骤：
     * 1. 在 stc/extend/think/oauth/driver 下实现一个 DriverInterface 驱动
     * 2. 在 think\oauth\OAuth::$drivers 中登记驱动别名
     * 3. 在此数组追加一条配置，keys 的值填后台「系统配置」中的配置项名称
     *
     * 字段说明：
     * name       平台显示名
     * driver     OAuth 扩展包中的驱动别名
     * web        是否支持网页授权跳转（小程序这类前端拿 code 的填 false）
     * state      授权回跳是否校验 state（防 CSRF）
     * authorize  平台授权页地址
     * client_key 授权页中 appid 对应的参数名（QQ 是 client_id，微信是 appid）
     * scope      授权作用域
     * keys       驱动配置项 => 系统配置名称
     *
     * @var array<string, array>
     */
    protected const OAUTH_PLATFORMS = [
        'qq' => [
            'name' => 'QQ',
            'driver' => 'qq_web',
            'web' => true,
            'state' => true,
            'authorize' => 'https://graph.qq.com/oauth2.0/authorize',
            'client_key' => 'client_id',
            'scope' => 'get_user_info',
            'keys' => [
                'appid' => 'oauth_qq_appid',
                'appkey' => 'oauth_qq_appkey',
            ],
        ],
        'wxxcx' => [
            'name' => '微信',
            'driver' => 'wechat_mini',
            'web' => false,
            'state' => false,
            'keys' => [
                'appid' => 'oauth_wxxcx_appid',
                'secret' => 'oauth_wxxcx_appsecret',
            ],
        ],
    ];

    /**
     * 供其他控制器读取的平台注册表（只读展示用）
     * @return array<string, array>
     */
    public static function platforms(): array
    {
        return self::OAUTH_PLATFORMS;
    }

    /**
     * 登录
     * @return string
     */
    public function index(): string
    {
        if ($this->request->isPost()) {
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
                $this->error($e->getMessage(), '', $this->loginUrl());
            }
            $account = trim((string)$data['username']);
            // 优先按用户名精确匹配，未命中再按手机号查找，兼容账号/手机号两种登录方式
            $user = UserInfo::where('username', $account)->findOrEmpty();
            if ($user->isEmpty() && $account !== '') {
                $user = UserInfo::where('mobile', $account)->findOrEmpty();
            }
            if ($user->isEmpty()) {
                $this->error('账号或密码错误', '', $this->loginUrl());
            }
            if (!password_verify($data['password'], $user->password)) {
                $this->error('账号或密码错误!', '', $this->loginUrl());
            }
            if ((int)$user->status !== 1) {
                $this->error('账号已被禁用，请联系管理员', '', $this->loginUrl());
            }
            $this->loginSuccess($user, '登陆成功', (string)$data['password']);
        }
        return $this->fetch('', ['oauth_platforms' => $this->webPlatforms()]);
    }

    /**
     * 登录页地址
     * @return string
     */
    private function loginUrl(): string
    {
        return urls('index/login/index');
    }

    /**
     * 用户中心「第三方账号」页地址
     * @return string
     */
    private function userOauthUrl(): string
    {
        return urls('user/index/oauth');
    }

    /**
     * 登录成功后的统一处理：更新登录信息、写会话、触发事件、跳转
     * @param UserInfo $user
     * @param string $msg
     * @param string|null $plain_password 明文密码，仅账号密码登录时传入，用于散列升级
     * @return void
     */
    private function loginSuccess(UserInfo $user, string $msg = '登陆成功', ?string $plain_password = null): void
    {
        $save_data = [
            'last_time' => time(),
            'last_ip' => $this->request->ip(),
        ];
        if ($plain_password !== null && password_needs_rehash((string)$user->password, PASSWORD_DEFAULT)) {
            $save_data['password'] = password_hash($plain_password, PASSWORD_DEFAULT);
        }
        $user->inc('login_num')->save($save_data);

        $user_data = $user->hidden(['password'])->toArray();
        $this->app->session->set('user', $user_data);
        EventHelper::instance()->listen('UserLogin', $user_data);

        $this->success($msg, [], urls('index/index'));
    }

    /**
     * 供模板渲染的、已开启网页授权的平台列表
     * @return array
     */
    private function webPlatforms(): array
    {
        $list = [];
        foreach (self::OAUTH_PLATFORMS as $type => $platform) {
            if (empty($platform['web'])) {
                continue;
            }
            // 所有必需配置项都已填写才展示入口（QQ 需要 appid + appkey）
            if (!$this->platformEnabled($type)) {
                continue;
            }
            $list[] = [
                'type' => $type,
                'name' => $platform['name'],
                'url' => $this->oauthUrl($type),
            ];
        }
        return $list;
    }

    /**
     * 平台配置是否完整可用
     * @param string $type
     * @return bool
     */
    private function platformEnabled(string $type): bool
    {
        if (!isset(self::OAUTH_PLATFORMS[$type])) {
            return false;
        }
        foreach (self::OAUTH_PLATFORMS[$type]['keys'] as $config_name) {
            if (trim((string)sys_config($config_name, '')) === '') {
                return false;
            }
        }
        return true;
    }

    /**
     * 第三方登录统一入口（支持多平台）
     *
     * 不带 code 时：跳转到对应平台的授权页
     * 带 code 时：换取用户信息 -> 已绑定则登录，未绑定则自动注册并登录
     *
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws \Throwable
     */
    public function oauth(): void
    {
        $type = strtolower(trim((string)$this->request->param('type', '')));
        if (!isset(self::OAUTH_PLATFORMS[$type])) {
            $this->error('不支持的登录方式', '', $this->loginUrl());
        }
        $platform = self::OAUTH_PLATFORMS[$type];

        // 用户在平台授权页点了取消
        if ($this->request->param('error')) {
            $is_bind = $this->bindIntent($type);
            $this->clearBindIntent($type);
            $this->error('已取消授权登录', '', $is_bind ? $this->userOauthUrl() : $this->loginUrl());
        }

        $code = trim((string)$this->request->param('code', ''));

        // 第一步：没有授权码，跳转到平台授权页
        if ($code === '') {
            if (empty($platform['web'])) {
                $this->error($platform['name'] . '登录不支持网页授权', '', $this->loginUrl());
            }
            $config = $this->platformConfig($type);
            $this->redirect($this->authorizeUrl($type, $platform, $config));
            return;
        }

        // 第二步：校验 state，防止 CSRF
        if (!empty($platform['state'])) {
            $this->checkState($type);
        }

        // 第三步：授权码换取第三方用户信息
        try {
            $oauth_user = (new OAuth($platform['driver'], $this->platformConfig($type)))->getUserInfo($code);
        } catch (\Throwable $e) {
            $this->clearBindIntent($type);
            $this->app->log->error('第三方登录失败[' . $type . ']: ' . $e->getMessage());
            $this->error('第三方登录失败，请稍后重试', '', $this->loginUrl());
        }

        if (empty($oauth_user['openid'])) {
            $this->clearBindIntent($type);
            $this->error('未获取到第三方账号信息', '', $this->loginUrl());
        }

        // 绑定已有账号：授权完成后把第三方账号写入当前登录用户
        if ($this->bindIntent($type)) {
            $this->clearBindIntent($type);
            $this->oauthBindUser($type, $platform, $oauth_user);
            return;
        }

        // 第四步：绑定登录 / 自动注册
        [$user, $is_new] = $this->oauthToUser($type, $platform, $oauth_user);
        $this->loginSuccess($user, $is_new ? '注册并登录成功' : '登陆成功');
    }

    /**
     * 发起绑定：必须已登录，记录绑定意图后跳转到平台授权页
     * @return void
     */
    public function bind(): void
    {
        $type = strtolower(trim((string)$this->request->param('type', '')));
        if (!isset(self::OAUTH_PLATFORMS[$type]) || empty(self::OAUTH_PLATFORMS[$type]['web'])) {
            $this->error('不支持的绑定方式', '', $this->userOauthUrl());
        }
        if (empty($this->user) || !isset($this->user['id'])) {
            $this->error('请先登录账号', '', $this->loginUrl());
        }
        $platform = self::OAUTH_PLATFORMS[$type];
        if (!$this->platformEnabled($type)) {
            $this->error($platform['name'] . '登录暂未开放', '', $this->userOauthUrl());
        }
        $exists = UserOauth::where(['uid' => $this->user['id'], 'type' => $type])->findOrEmpty();
        if (!$exists->isEmpty()) {
            $this->error('您已绑定' . $platform['name'] . '账号，无需重复绑定', '', $this->userOauthUrl());
        }

        $this->setBindIntent($type);
        $this->redirect($this->authorizeUrl($type, $platform, $this->platformConfig($type)));
    }

    /**
     * 读取平台的驱动配置
     * @param string $type
     * @return array
     * @throws \Throwable
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function platformConfig(string $type): array
    {
        $platform = self::OAUTH_PLATFORMS[$type];
        $config = [];
        foreach ($platform['keys'] as $key => $config_name) {
            $config[$key] = trim((string)sys_config($config_name, ''));
        }
        $config['redirect_uri'] = $this->redirectUri($type);

        if ($config['appid'] === '') {
            $this->error($platform['name'] . '登录暂未开放', '', $this->loginUrl());
        }
        return $config;
    }

    /**
     * 拼装平台授权页地址
     * @param string $type
     * @param array $platform
     * @param array $config
     * @return string
     */
    private function authorizeUrl(string $type, array $platform, array $config): string
    {
        $query = [
            'response_type' => 'code',
            $platform['client_key'] => $config['appid'],
            'redirect_uri' => $config['redirect_uri'],
            'scope' => $platform['scope'],
        ];

        if (!empty($platform['state'])) {
            $state = CodeHelper::randomString(16);
            $this->app->session->set($this->stateKey($type), $state);
            $query['state'] = $state;
        }

        $authorize = (string)$platform['authorize'];
        return $authorize . (str_contains($authorize, '?') ? '&' : '?') . http_build_query($query);
    }

    /**
     * 校验授权回跳的 state（一次性使用）
     * @param string $type
     * @return void
     */
    private function checkState(string $type): void
    {
        $key = $this->stateKey($type);
        $session_state = (string)$this->app->session->get($key, '');
        $state = (string)$this->request->param('state', '');
        // 无论校验是否通过都清除，避免重复使用
        $this->app->session->delete($key);

        if ($session_state === '' || !hash_equals($session_state, $state)) {
            $this->clearBindIntent($type);
            $this->error('登录状态已失效，请重新登录', '', $this->loginUrl());
        }
    }

    /**
     * 把第三方用户信息落到本站账号：已绑定则返回原账号，否则自动注册
     * @param string $type
     * @param array $platform
     * @param array $oauth_user
     * @return array{0: UserInfo, 1: bool} [用户模型, 是否新注册]
     */
    private function oauthToUser(string $type, array $platform, array $oauth_user): array
    {
        $bind = $this->findOauthBind($type, $oauth_user);

        if (!empty($bind)) {
            $user = (new UserInfo())->findOrEmpty($bind->uid);
            if (!$user->isEmpty()) {
                if ((int)$user->status !== 1) {
                    $this->error('账号已被禁用，请联系管理员', '', $this->loginUrl());
                }
                $this->syncOauthProfile($bind, $oauth_user);
                return [$user, false];
            }
            // 绑定记录还在但用户已被删除，清掉脏绑定后走注册流程
            $bind->delete();
        }

        return [$this->oauthRegister($type, $platform, $oauth_user), true];
    }

    /**
     * 按 unionid / openid 查找绑定记录（unionid 跨应用更稳定，优先使用）
     * @param string $type
     * @param array $oauth_user
     * @return UserOauth|null
     */
    private function findOauthBind(string $type, array $oauth_user): ?UserOauth
    {
        if (!empty($oauth_user['unionid'])) {
            $bind = UserOauth::where(['type' => $type, 'unionid' => $oauth_user['unionid']])->findOrEmpty();
            if (!$bind->isEmpty()) {
                return $bind;
            }
        }
        $bind = UserOauth::where(['type' => $type, 'openid' => $oauth_user['openid']])->findOrEmpty();
        return $bind->isEmpty() ? null : $bind;
    }

    /**
     * 第三方登录入口地址（路由规则为 oauth/<type>，例如 /oauth/qq.html）
     *
     * 后台系统配置 url_common_param=false，直接传 vars 会把参数拼进路径。
     * 这里把 type 交给路由变量，生成一条固定 URL，便于在开放平台登记回调地址。
     *
     * @param string $type
     * @return string
     */
    private function oauthUrl(string $type): string
    {
        return urls('index/login/oauth', ['type' => $type]);
    }

    /**
     * 授权回调地址
     *
     * 优先读取后台配置项 oauth_{type}_redirect_uri，未配置时按站点域名自动拼装。
     * 注意：最终地址必须与开放平台后台登记的回调地址完全一致，否则平台会拒绝回跳。
     *
     * @param string $type
     * @return string
     */
    private function redirectUri(string $type): string
    {
        $custom = trim((string)sys_config('oauth_' . $type . '_redirect_uri', ''));
        if ($custom !== '') {
            return $custom;
        }

        $domain = rtrim((string)sys_config('site_domain', ''), '/');
        if ($domain === '') {
            $domain = rtrim($this->request->domain(), '/');
        }
        $path = $this->oauthUrl($type);

        return $domain . (str_starts_with($path, '/') ? $path : '/' . $path);
    }

    /**
     * @param string $type
     * @return string
     */
    private function stateKey(string $type): string
    {
        return 'oauth_state_' . $type;
    }

    /**
     * @param string $type
     * @return string
     */
    private function bindKey(string $type): string
    {
        return 'oauth_bind_' . $type;
    }

    /**
     * 记录绑定意图（授权完成后据此写入绑定而非注册）
     * @param string $type
     * @return void
     */
    private function setBindIntent(string $type): void
    {
        $this->app->session->set($this->bindKey($type), (int)$this->user['id']);
    }

    /**
     * @param string $type
     * @return bool
     */
    private function bindIntent(string $type): bool
    {
        return (int)$this->app->session->get($this->bindKey($type), 0) > 0;
    }

    /**
     * @param string $type
     * @return void
     */
    private function clearBindIntent(string $type): void
    {
        $this->app->session->delete($this->bindKey($type));
    }

    /**
     * 授权完成后把第三方账号绑定到当前登录用户
     * @param string $type
     * @param array $platform
     * @param array $oauth_user
     * @return void
     */
    private function oauthBindUser(string $type, array $platform, array $oauth_user): void
    {
        $uid = (int)$this->app->session->get($this->bindKey($type), 0);
        $this->clearBindIntent($type);
        if ($uid <= 0 || empty($this->user) || (int)($this->user['id'] ?? 0) !== $uid) {
            $this->error('登录状态已失效，请重新登录后绑定', '', $this->loginUrl());
        }

        // 该第三方账号是否已绑定其他用户
        $existing = $this->findOauthBind($type, $oauth_user);
        if (!empty($existing)) {
            if ((int)$existing->uid === $uid) {
                $this->success('您已绑定该' . $platform['name'] . '账号', [], $this->userOauthUrl());
            }
            $this->error('该' . $platform['name'] . '账号已绑定其他用户', '', $this->userOauthUrl());
        }

        $exists = UserOauth::where(['uid' => $uid, 'type' => $type])->findOrEmpty();
        if (!$exists->isEmpty()) {
            $this->error('您已绑定' . $platform['name'] . '账号，请先解绑', '', $this->userOauthUrl());
        }

        UserOauth::create($this->oauthRecord($uid, $type, $oauth_user));
        $this->success('绑定成功', [], $this->userOauthUrl());
    }

    /**
     * 组装 user_oauth 记录
     * @param int $uid
     * @param string $type
     * @param array $oauth_user
     * @return array
     */
    private function oauthRecord(int $uid, string $type, array $oauth_user): array
    {
        return [
            'uid' => $uid,
            'type' => $type,
            'openid' => (string)$oauth_user['openid'],
            'unionid' => mb_substr((string)($oauth_user['unionid'] ?? ''), 0, 64),
            'nickname' => mb_substr(trim((string)($oauth_user['nickname'] ?? '')), 0, 64),
            'avatar' => mb_substr((string)($oauth_user['avatar'] ?? ''), 0, 500),
        ];
    }

    /**
     * 同步第三方昵称/头像（仅原值为空时补齐，不覆盖用户资料）
     * @param UserOauth $bind
     * @param array $oauth_user
     * @return void
     */
    private function syncOauthProfile(UserOauth $bind, array $oauth_user): void
    {
        $save = [];
        if (empty($bind->unionid) && !empty($oauth_user['unionid'])) {
            $save['unionid'] = mb_substr((string)$oauth_user['unionid'], 0, 64);
        }
        if (empty($bind->nickname) && !empty($oauth_user['nickname'])) {
            $save['nickname'] = mb_substr(trim((string)$oauth_user['nickname']), 0, 64);
        }
        if (empty($bind->avatar) && !empty($oauth_user['avatar'])) {
            $save['avatar'] = mb_substr((string)$oauth_user['avatar'], 0, 500);
        }
        if (!empty($save)) {
            $bind->save($save);
        }
    }

    /**
     * 第三方账号自动注册
     * @param string $type
     * @param array $platform
     * @param array $oauth_user
     * @return UserInfo
     */
    private function oauthRegister(string $type, array $platform, array $oauth_user): UserInfo
    {
        $user = new UserInfo();
        $user->username = $this->buildUsername($type);
        // 第三方注册没有明文密码，写入一个不可逆的随机散列
        $user->password = password_hash(CodeHelper::randomString(16), PASSWORD_DEFAULT);
        $user->nickname = $this->buildNickname($platform, $oauth_user);
        $user->avatar = mb_substr((string)($oauth_user['avatar'] ?? ''), 0, 500);
        $user->sex = $this->buildSex($oauth_user);
        $user->mobile = null;
        $user->last_ip = $this->request->ip();
        $user->last_time = time();
        $user->login_num = 0;
        $user->save();

        UserOauth::create($this->oauthRecord((int)$user->id, $type, $oauth_user));

        $user_data = $user->hidden(['password'])->toArray();
        EventHelper::instance()->listen('UserRegister', $user_data);

        return $user;
    }

    /**
     * 生成不重复的用户名
     * @param string $type
     * @return string
     */
    private function buildUsername(string $type): string
    {
        for ($i = 0; $i < 10; $i++) {
            $username = $type . '_' . CodeHelper::randomString(12);
            if (UserInfo::where('username', $username)->count() === 0) {
                return $username;
            }
        }
        // 兜底：加上时间戳，几乎不可能再冲突
        return $type . '_' . time() . CodeHelper::randomString(10);
    }

    /**
     * @param array $platform
     * @param array $oauth_user
     * @return string
     */
    private function buildNickname(array $platform, array $oauth_user): string
    {
        $nickname = trim((string)($oauth_user['nickname'] ?? ''));
        if ($nickname !== '') {
            return mb_substr($nickname, 0, 20);
        }
        return $platform['name'] . '用户' . CodeHelper::randomString(10);
    }

    /**
     * 性别映射：0 未知 / 1 男 / 2 女
     * @param array $oauth_user
     * @return int
     */
    private function buildSex(array $oauth_user): int
    {
        $gender = (string)($oauth_user['raw']['gender'] ?? '');
        return match ($gender) {
            '男', 'male', '1' => 1,
            '女', 'female', '2' => 2,
            default => 0,
        };
    }
}
