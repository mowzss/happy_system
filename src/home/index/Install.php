<?php
declare(strict_types=1);

namespace app\home\index;

use app\common\util\SqlExecutor;
use app\logic\system\ConfigLogic;
use happy\admin\libs\Controller;
use PDO;
use think\facade\Config;
use think\facade\Db;
use think\facade\Request;
use think\response\Json;
use Throwable;

/**
 * 系统安装向导
 *
 * 设计要点：
 * 1. 单页向导对应单一 api 入口，所有动作通过 action 分发，避免多个 URL 与路由规则耦合。
 * 2. 步骤状态保存在 runtime/install/state.json，不依赖缓存与数据库；安装锁落在 config/install.lock。
 * 3. 每次写操作校验安装令牌，并按状态机校验前置步骤，禁止直接 POST 触发建表。
 * 4. 数据库配置与系统配置使用 PHP 字面量写入、先备份、原子替换；密码不写入状态文件。
 * 5. 安装拆分为 schema / admin / finalize 三个独立请求，保证新写入的数据库配置在后续请求生效。
 */
class Install extends Controller
{
    /** 允许分发的动作 */
    private const ACTIONS = [
        'status',
        'check_environment',
        'check_database',
        'save_database',
        'install_schema',
        'install_admin',
        'install_finalize',
        'reset',
    ];

    /** 安装步骤顺序 */
    private const array STEPS = ['schema', 'admin', 'finalize'];

    /** @var array<string, mixed> 当前请求的状态快照 */
    private array $state = [];

    /**
     * 安装向导固定使用默认模板，不查询数据库、不依赖主题配置。
     */
    protected function initialize(): void
    {
        parent::initialize();
        $this->app->config->set([
            'view_dir_name' => 'view' . DIRECTORY_SEPARATOR . 'home_style' . DIRECTORY_SEPARATOR . 'default',
        ], 'view');
    }

    /**
     * 向导页面
     */
    public function index(): string
    {
        $installed = $this->isInstalled();
        $state = $installed ? [] : $this->loadState();

        $boot = [
            'api' => urls('api'),
            'token' => $state['token'] ?? '',
            'installed' => $installed,
            'entrance' => $this->detectEntrance(),
            'state' => $this->publicState($state),
            'php' => PHP_VERSION,
        ];

        $this->assign('boot', $boot);
        // 预先序列化为字符串，避免模板标签内嵌表达式被引擎误解析（含 | 的常量会与过滤器语法冲突）
        $this->assign('boot_json', json_encode(
            $boot,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ));
        $this->assign('entrance_url', '/' . ltrim($boot['entrance'], '/'));
        return $this->fetch($installed ? 'installed' : 'index');
    }

    /**
     * 旧版「数据库配置」页面地址：保留入口，引导至单页向导
     */
    public function data(): string
    {
        return $this->fetch('data');
    }

    /**
     * 旧版「管理员设置」页面地址：保留入口，引导至单页向导
     */
    public function set(): string
    {
        return $this->fetch('set');
    }

    /**
     * 统一 API 入口
     */
    public function api(): Json
    {
        try {
            if (!Request::isPost()) {
                return $this->fail('INVALID_METHOD', '仅支持 POST 请求');
            }
            $action = (string)Request::post('action', '');
            if (!in_array($action, self::ACTIONS, true)) {
                return $this->fail('UNKNOWN_ACTION', '未知的安装动作');
            }

            $state = $this->loadState();
            $this->state = $state;

            // 安装完成后仅允许查询状态与页面提示
            if ($this->isInstalled() && !in_array($action, ['status'], true)) {
                return $this->fail('ALREADY_INSTALLED', '系统已安装，安装入口已锁定');
            }
            if (!$this->verifyToken($state)) {
                return $this->fail('INVALID_TOKEN', '安装令牌无效，请刷新页面后重试');
            }

            return match ($action) {
                'status' => $this->actionStatus(),
                'check_environment' => $this->actionCheckEnvironment(),
                'check_database' => $this->actionCheckDatabase(),
                'save_database' => $this->actionSaveDatabase(),
                'install_schema' => $this->actionInstallSchema(),
                'install_admin' => $this->actionInstallAdmin(),
                'install_finalize' => $this->actionInstallFinalize(),
                'reset' => $this->actionReset(),
            };
        } catch (Throwable $e) {
            $this->log('exception', $e->getMessage());
            // 业务异常以 CODE|消息 形式抛出，保留可读的错误码给前端
            $message = $e->getMessage();
            if (str_contains($message, '|')) {
                [$code, $message] = explode('|', $message, 2);
                return $this->fail($code, $message);
            }
            return $this->fail('EXCEPTION', '安装过程发生异常：' . $message);
        }
    }

    // ------------------------------------------------------------------
    // 动作实现
    // ------------------------------------------------------------------

    private function actionStatus(): Json
    {
        return $this->ok('状态读取成功', [
            'installed' => $this->isInstalled(),
            'state' => $this->publicState($this->state),
        ]);
    }

    private function actionCheckEnvironment(): Json
    {
        $report = $this->environmentReport();
        $this->state['env_checked'] = $report['passed'];
        $this->state['env'] = [
            'php' => $report['php'],
            'passed' => $report['passed'],
        ];
        if ($report['passed'] && $this->stageIndex($this->state['stage'] ?? '') < 1) {
            $this->state['stage'] = 'database';
        }
        $this->persist();

        $this->log('check_environment', $report['passed'] ? 'passed' : 'failed');
        return $this->ok($report['passed'] ? '环境检测通过' : '环境检测未通过', $report);
    }

    private function actionCheckDatabase(): Json
    {
        $this->requireEnvChecked();
        $db = $this->databaseInput();

        $pdo = $this->connectPdo($db);
        $version = (string)$pdo->query('SELECT VERSION() AS v')->fetchColumn();
        if ($this->mysqlVersion($version) < 5.7) {
            return $this->fail('MYSQL_TOO_OLD', 'MySQL 版本过低（当前 ' . $version . '），需要 5.7 或更高版本');
        }

        $tables = $this->existingTables($pdo, $db['prefix']);
        $charset = (string)$pdo->query("SELECT @@character_set_database")->fetchColumn();

        $this->state['db_checked'] = true;
        $this->state['db'] = [
            'host' => $db['host'],
            'port' => $db['port'],
            'name' => $db['name'],
            'user' => $db['user'],
            'prefix' => $db['prefix'],
            'version' => $version,
        ];
        $this->persist();

        $this->log('check_database', sprintf('ok %s:%s/%s prefix=%s tables=%d', $db['host'], $db['port'], $db['name'], $db['prefix'], count($tables)));
        return $this->ok('数据库连接成功', [
            'version' => $version,
            'charset' => $charset,
            'prefix' => $db['prefix'],
            'existing_tables' => $tables,
            'has_data' => $tables !== [],
        ]);
    }

    private function actionSaveDatabase(): Json
    {
        $this->requireEnvChecked();
        if (empty($this->state['db_checked'])) {
            return $this->fail('STEP_ORDER', '请先完成数据库连接测试');
        }

        $db = $this->databaseInput();
        $pdo = $this->connectPdo($db);
        $tables = $this->existingTables($pdo, $db['prefix']);
        if ($tables !== [] && !$this->overwriteConfirmed()) {
            return $this->fail('DATA_EXISTS', '目标数据库已存在 ' . count($tables) . ' 张同前缀数据表，请先勾选覆盖确认');
        }

        $path = $this->app->getConfigPath() . 'database.php';
        if (!$this->writeDatabaseConfig($path, $db)) {
            return $this->fail('WRITE_CONFIG', '写入 config/database.php 失败，请检查目录写权限');
        }

        $this->state['db_saved'] = true;
        $this->state['db'] = [
            'host' => $db['host'],
            'port' => $db['port'],
            'name' => $db['name'],
            'user' => $db['user'],
            'prefix' => $db['prefix'],
            'version' => (string)$pdo->query('SELECT VERSION() AS v')->fetchColumn(),
        ];
        $this->state['stage'] = 'account';
        $this->state['steps'] = [];
        $this->state['last_error'] = '';
        $this->persist();

        $this->log('save_database', 'config/database.php written');
        return $this->ok('数据库配置已保存', ['prefix' => $db['prefix']]);
    }

    private function actionInstallSchema(): Json
    {
        $this->requireDbSaved();
        if (!empty($this->state['steps']['schema'])) {
            return $this->fail('STEP_REPEATED', '数据表已初始化，无需重复执行');
        }

        $sqlFile = $this->app->getBasePath() . 'common' . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'install.sql';
        if (!is_file($sqlFile)) {
            return $this->fail('SQL_MISSING', '缺少安装数据文件 system/install.sql');
        }

        try {
            // 使用公共 SQL 执行器，前缀由新写入的 config/database.php 提供
            (new SqlExecutor())->execute('system/install.sql');
            $count = count(Db::query("SHOW TABLES"));
        } catch (Throwable $e) {
            $this->state['last_error'] = '初始化数据表失败：' . $e->getMessage();
            $this->persist();
            return $this->fail('SQL_FAILED', $this->state['last_error']);
        }

        $this->state['steps']['schema'] = true;
        $this->state['stage'] = 'installing';
        $this->persist();
        $this->log('install_schema', 'tables=' . $count);
        return $this->ok('数据表初始化完成', ['tables' => $count]);
    }

    private function actionInstallAdmin(): Json
    {
        $this->requireDbSaved();
        if (empty($this->state['steps']['schema'])) {
            return $this->fail('STEP_ORDER', '请先初始化数据表');
        }
        if (!empty($this->state['steps']['admin'])) {
            return $this->fail('STEP_REPEATED', '管理员已创建，无需重复执行');
        }

        $account = $this->accountInput();
        if ($account['error'] !== '') {
            return $this->fail('INVALID_ACCOUNT', $account['error']);
        }
        $this->ensureEntrance($account['entrance']);

        try {
            $exists = Db::name('user_info')->where('username', $account['username'])->find();
            if ($exists) {
                return $this->fail('ADMIN_EXISTS', '管理员账号已存在，请更换用户名后重试');
            }
            // 登录表单提交的是 encrypt.md5(明文)，Login.php 用 password_verify($提交值, $hash) 校验；
            // 与 admin/user/Info.php 的 password_hash(md5($password), ...) 约定保持一致
            $id = Db::name('user_info')->insertGetId([
                'username' => $account['username'],
                'password' => password_hash(md5($account['password']), PASSWORD_DEFAULT),
                'nickname' => '超级管理员',
                'group_id' => 1,
                'auth_id' => 1,
                'status' => 1,
                'create_time' => time(),
                'update_time' => time(),
            ]);
            if ($account['site_name'] !== '') {
                Db::name('system_config')
                    ->where('name', 'site_name')
                    ->where('module', 'system')
                    ->update(['value' => $account['site_name'], 'update_time' => time()]);
            }
        } catch (Throwable $e) {
            $this->state['last_error'] = '创建管理员失败：' . $e->getMessage();
            $this->persist();
            return $this->fail('ADMIN_FAILED', $this->state['last_error']);
        }

        $this->state['steps']['admin'] = true;
        $this->state['account'] = [
            'username' => $account['username'],
            'site_name' => $account['site_name'],
            'entrance' => $account['entrance'],
            'user_id' => (int)$id,
        ];
        // 密码不落盘
        $this->persist();
        $this->log('install_admin', 'user_id=' . $id . ' username=' . $account['username']);
        return $this->ok('管理员账号创建完成', ['username' => $account['username']]);
    }

    private function actionInstallFinalize(): Json
    {
        $this->requireDbSaved();
        if (empty($this->state['steps']['schema']) || empty($this->state['steps']['admin'])) {
            return $this->fail('STEP_ORDER', '请先完成数据表初始化与管理员创建');
        }
        if (!empty($this->state['steps']['finalize'])) {
            return $this->fail('STEP_REPEATED', '系统已完成安装');
        }

        $account = $this->state['account'] ?? [];
        $username = (string)($account['username'] ?? '');
        $entrance = (string)($account['entrance'] ?? 'admin.php');
        if ($username === '') {
            return $this->fail('ACCOUNT_MISSING', '管理员信息缺失，请重置安装流程后重试');
        }

        $warnings = [];
        $happyPath = $this->app->getConfigPath() . 'happy.php';
        if (!$this->writeHappyConfig($happyPath, $username, $entrance)) {
            $this->state['last_error'] = '写入 config/happy.php 失败，请检查目录写权限';
            $this->persist();
            return $this->fail('WRITE_CONFIG', $this->state['last_error']);
        }

        // 同一请求内让升级命令看到已安装状态
        $this->app->config->set([
            'installed' => true,
            'auth_admin' => $username,
            'admin_entrance' => $entrance,
        ], 'happy');

        try {
            $output = $this->app->console->call('admin:upgrade')->fetch();
            $this->log('admin_upgrade', mb_substr((string)$output, 0, 2000));
        } catch (Throwable $e) {
            // 升级脚本失败不阻断安装，记录告警由运维在后台升级入口重试
            $warnings[] = '升级脚本执行有告警：' . $e->getMessage();
            $this->log('admin_upgrade', 'warning: ' . $e->getMessage());
        }

        try {
            $this->writeLock($username, $entrance);
            $this->clearRuntimeCaches();
        } catch (Throwable $e) {
            $warnings[] = '缓存清理未完成：' . $e->getMessage();
        }

        $this->state['steps']['finalize'] = true;
        $this->state['stage'] = 'done';
        $this->state['finished_at'] = date('Y-m-d H:i:s');
        $this->state['warnings'] = $warnings;
        $this->persist();

        $this->log('install_finalize', 'done entrance=' . $entrance . ' warnings=' . count($warnings));
        return $this->ok('安装完成', [
            'entrance' => '/' . ltrim($entrance, '/'),
            'username' => $username,
            'warnings' => $warnings,
        ]);
    }

    /**
     * 重置未完成的安装：恢复配置备份、清除步骤状态，前端刷新后取得新令牌
     */
    private function actionReset(): Json
    {
        if ($this->state['stage'] === 'done' || $this->isInstalled()) {
            return $this->fail('RESET_FORBIDDEN', '系统已安装，不能通过向导重置');
        }
        $restored = $this->restoreBackups();
        $stateFile = $this->statePath();
        if (is_file($stateFile)) {
            @unlink($stateFile);
        }
        $this->log('reset', 'restored=' . implode(',', $restored));
        return $this->ok('安装流程已重置', ['reload' => true, 'restored' => $restored]);
    }

    // ------------------------------------------------------------------
    // 状态、令牌与安装锁
    // ------------------------------------------------------------------

    private function stateDir(): string
    {
        return rtrim($this->app->getRuntimePath(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR;
    }

    private function statePath(): string
    {
        return $this->stateDir() . 'state.json';
    }

    private function lockPath(): string
    {
        return $this->app->getConfigPath() . 'install.lock';
    }

    private function backupDir(): string
    {
        return $this->stateDir() . 'backup' . DIRECTORY_SEPARATOR;
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function loadState(): array
    {
        $file = $this->statePath();
        $state = [];
        if (is_file($file)) {
            $decoded = json_decode((string)file_get_contents($file), true);
            if (is_array($decoded)) {
                $state = $decoded;
            }
        }
        if (empty($state['token'])) {
            $state = array_merge($state, [
                'token' => bin2hex(random_bytes(16)),
                'stage' => 'environment',
                'env_checked' => false,
                'db_checked' => false,
                'db_saved' => false,
                'db' => [],
                'account' => [],
                'steps' => [],
                'last_error' => '',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $this->state = $state;
            $this->persist();
        }
        return $state;
    }

    private function persist(): void
    {
        $this->ensureDir($this->stateDir());
        $this->atomicWrite($this->statePath(), json_encode($this->state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    /**
     * 输出到浏览器的公开状态，剔除令牌等敏感字段
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function publicState(array $state): array
    {
        return [
            'stage' => $state['stage'] ?? 'environment',
            'env_checked' => (bool)($state['env_checked'] ?? false),
            'db_checked' => (bool)($state['db_checked'] ?? false),
            'db_saved' => (bool)($state['db_saved'] ?? false),
            'db' => $state['db'] ?? [],
            'account' => [
                'username' => $state['account']['username'] ?? '',
                'site_name' => $state['account']['site_name'] ?? '',
            ],
            'steps' => $state['steps'] ?? [],
            'last_error' => $state['last_error'] ?? '',
            'warnings' => $state['warnings'] ?? [],
            'finished_at' => $state['finished_at'] ?? '',
            'entrance' => $state['account']['entrance'] ?? $this->detectEntrance(),
        ];
    }

    private function verifyToken(array $state): bool
    {
        $token = (string)Request::post('token', '');
        return $token !== '' && hash_equals((string)($state['token'] ?? ''), $token);
    }

    private function isInstalled(): bool
    {
        return Config::get('happy.installed', false) === true || is_file($this->lockPath());
    }

    private function writeLock(string $username, string $entrance): void
    {
        $this->atomicWrite($this->lockPath(), json_encode([
                'installed_at' => date('Y-m-d H:i:s'),
                'username' => $username,
                'entrance' => $entrance,
                'php' => PHP_VERSION,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    private function requireEnvChecked(): void
    {
        if (empty($this->state['env_checked'])) {
            throw new \RuntimeException('ENV_NOT_CHECKED|请先完成环境检测');
        }
    }

    private function requireDbSaved(): void
    {
        $this->requireEnvChecked();
        if (empty($this->state['db_saved'])) {
            throw new \RuntimeException('DB_NOT_SAVED|请先保存数据库配置');
        }
    }

    private function stageIndex(string $stage): int
    {
        return array_search($stage, ['environment', 'database', 'account', 'installing', 'done'], true) ?: 0;
    }

    // ------------------------------------------------------------------
    // 环境检测
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function environmentReport(): array
    {
        $items = [];
        $add = function (string $group, string $name, bool $ok, string $current, string $hint = '', bool $required = true) use (&$items): void {
            $items[] = [
                'group' => $group,
                'name' => $name,
                'ok' => $ok,
                'current' => $current,
                'hint' => $hint,
                'required' => $required,
            ];
        };

        $phpOk = version_compare(PHP_VERSION, '8.4', '>=');
        $add('运行环境', 'PHP 版本', $phpOk, PHP_VERSION, '需要 PHP 8.4 或更高（composer.json 要求）');
        $add('运行环境', 'PDO MySQL', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? '已启用' : '未启用', '数据库读写必需');
        $add('运行环境', 'JSON', extension_loaded('json'), extension_loaded('json') ? '已启用' : '未启用', '配置与接口序列化必需');

        foreach (['curl' => '远程请求', 'fileinfo' => '文件类型识别', 'openssl' => '加密与安全', 'gd' => '图片处理', 'mbstring' => '多字节字符串', 'redis' => '缓存与队列', 'ctype' => '字符校验'] as $ext => $label) {
            $loaded = extension_loaded($ext);
            $add('PHP 扩展', $ext . '（' . $label . '）', $loaded, $loaded ? '已启用' : '未启用', $loaded ? '' : '请安装并启用 ' . $ext . ' 扩展');
        }
        $add('运行环境', '禁用函数', !in_array('putenv', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true), '正常', 'putenv 被禁用会影响部分命令行任务', false);

        $dirs = [
            'config/' => $this->app->getConfigPath(),
            'runtime/' => $this->app->getRuntimePath(),
            'public/' => $this->app->getRootPath() . 'public' . DIRECTORY_SEPARATOR,
            'public/static/' => $this->app->getRootPath() . 'public' . DIRECTORY_SEPARATOR . 'static' . DIRECTORY_SEPARATOR,
        ];
        foreach ($dirs as $label => $path) {
            $writable = is_dir($path) && is_writable($path);
            $add('目录权限', $label, $writable, $writable ? '可写' : '不可写', $writable ? '' : '请将目录属主设为 Web 服务运行用户并赋予写权限');
        }

        $sqlFile = $this->app->getBasePath() . 'common' . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'install.sql';
        $dbTpl = $this->app->getBasePath() . 'common' . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'database.tpl';
        $happyTpl = $this->app->getBasePath() . 'common' . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'happy.tpl';
        foreach (['install.sql' => $sqlFile, 'database.tpl' => $dbTpl, 'happy.tpl' => $happyTpl] as $label => $path) {
            $ok = is_file($path) && is_readable($path);
            $add('安装文件', $label, $ok, $ok ? '存在' : '缺失', $ok ? '' : '请确认 composer 包 happy-admin-system 已完整部署');
        }

        $failed = array_values(array_filter($items, static fn(array $i): bool => $i['required'] && !$i['ok']));
        return [
            'passed' => $failed === [],
            'php' => PHP_VERSION,
            'server' => (string)($_SERVER['SERVER_SOFTWARE'] ?? ''),
            'items' => $items,
            'failed' => count($failed),
            'summary' => [
                'total' => count($items),
                'required' => count(array_filter($items, static fn(array $i): bool => $i['required'])),
                'passed' => count(array_filter($items, static fn(array $i): bool => $i['ok'])),
            ],
        ];
    }

    // ------------------------------------------------------------------
    // 数据库连接与参数校验
    // ------------------------------------------------------------------

    /**
     * @return array{host:string,port:int,name:string,user:string,pass:string,prefix:string}
     */
    private function databaseInput(): array
    {
        $host = trim((string)Request::post('db_host', '127.0.0.1'));
        $port = (int)Request::post('db_port', 3306);
        $name = trim((string)Request::post('db_name', ''));
        $user = trim((string)Request::post('db_user', ''));
        $pass = (string)Request::post('db_pass', '');
        $prefix = trim((string)Request::post('db_prefix', 'ha_'));

        if (!preg_match('/^[A-Za-z0-9_.\-:\[\]]{1,120}$/', $host)) {
            throw new \RuntimeException('INVALID_INPUT|数据库主机格式不正确');
        }
        if ($port < 1 || $port > 65535) {
            throw new \RuntimeException('INVALID_INPUT|数据库端口必须在 1-65535 之间');
        }
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            throw new \RuntimeException('INVALID_INPUT|数据库名称只能包含字母、数字与下划线');
        }
        if ($user === '' || preg_match('/[\r\n]/', $user)) {
            throw new \RuntimeException('INVALID_INPUT|数据库用户名不能为空');
        }
        if (preg_match('/[\r\n\x00]/', $pass)) {
            throw new \RuntimeException('INVALID_INPUT|数据库密码包含非法字符');
        }
        if (!preg_match('/^[A-Za-z][A-Za-z0-9]{0,19}_$/', $prefix)) {
            throw new \RuntimeException('INVALID_INPUT|表前缀须以字母开头，由字母数字组成并以下划线结尾，例如 ha_');
        }

        return compact('host', 'port', 'name', 'user', 'pass', 'prefix');
    }

    /**
     * @param array{host:string,port:int,name:string,user:string,pass:string,prefix:string} $db
     */
    private function connectPdo(array $db): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']);
        try {
            return new PDO($dsn, $db['user'], $db['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (\PDOException $e) {
            throw new \RuntimeException('DB_CONNECT_FAILED|数据库连接失败：' . $this->friendlyDbError($e->getMessage()));
        }
    }

    /**
     * @return string[]
     */
    private function existingTables(PDO $pdo, string $prefix): array
    {
        // MySQL 5.7 不允许 SHOW TABLES LIKE 使用预处理占位符，改在 PHP 侧按前缀过滤
        $rows = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        return array_values(array_filter(
            array_map('strval', $rows),
            static fn(string $table): bool => str_starts_with($table, $prefix)
        ));
    }

    private function friendlyDbError(string $message): string
    {
        return match (true) {
            str_contains($message, 'Access denied') => '账号或密码错误，或该用户无权访问此数据库',
            str_contains($message, 'Unknown database') => '数据库不存在，请先在 MySQL 中创建',
            str_contains($message, 'Connection refused'), str_contains($message, 'timed out') => '主机或端口不可达，请检查地址与防火墙',
            default => $message,
        };
    }

    private function mysqlVersion(string $version): float
    {
        if (preg_match('/^(\d+)\.(\d+)\.(\d+)/', $version, $m)) {
            return (float)($m[1] . '.' . $m[2]);
        }
        return 0.0;
    }

    private function overwriteConfirmed(): bool
    {
        return in_array((string)Request::post('overwrite', ''), ['1', 'true', 'on', 'yes'], true);
    }

    // ------------------------------------------------------------------
    // 管理员参数校验
    // ------------------------------------------------------------------

    /**
     * @return array{username:string,password:string,site_name:string,entrance:string,error:string}
     */
    private function accountInput(): array
    {
        $username = trim((string)Request::post('admin_username', ''));
        $password = (string)Request::post('admin_password', '');
        $confirm = (string)Request::post('admin_password_confirm', '');
        $siteName = trim((string)Request::post('site_name', ''));
        $entrance = trim((string)Request::post('admin_entrance', ''));
        if ($entrance === '') {
            $entrance = $this->detectEntrance();
        }

        $error = '';
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{2,31}$/', $username)) {
            $error = '管理员账号须以字母开头，长度 3-32 位，仅含字母、数字与下划线';
        } elseif (strlen($password) < 8 || strlen($password) > 72) {
            $error = '管理员密码长度须为 8-72 位';
        } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $error = '管理员密码须同时包含字母与数字';
        } elseif ($password !== $confirm) {
            $error = '两次输入的密码不一致';
        } elseif (mb_strlen($siteName) > 60) {
            $error = '站点名称不能超过 60 个字符';
        } elseif (!preg_match('/^[A-Za-z0-9_\-]{1,40}\.php$/', $entrance)) {
            $error = '后台入口文件名不合法（示例：admin.php）';
        }

        return [
            'username' => $username,
            'password' => $password,
            'site_name' => $siteName,
            'entrance' => $entrance,
            'error' => $error,
        ];
    }

    /**
     * 探测 public/ 下真实可用的后台入口文件，避免安装完成后链接指向不存在的文件
     */
    private function detectEntrance(): string
    {
        $public = $this->app->getRootPath() . 'public' . DIRECTORY_SEPARATOR;
        $current = (string)Config::get('happy.admin_entrance', 'admin.php');
        if (preg_match('/^[A-Za-z0-9_\-]{1,40}\.php$/', $current) && is_file($public . $current)) {
            return $current;
        }
        return is_file($public . 'admin.php') ? 'admin.php' : 'admin.php';
    }

    /**
     * 自定义后台入口不存在时，从 admin.php 复制一份（安装器常见做法）
     */
    private function ensureEntrance(string $entrance): void
    {
        $public = $this->app->getRootPath() . 'public' . DIRECTORY_SEPARATOR;
        $target = $public . $entrance;
        if (is_file($target)) {
            return;
        }
        $source = $public . 'admin.php';
        if (!is_file($source) || !@copy($source, $target)) {
            throw new \RuntimeException('ENTRANCE_MISSING|后台入口文件不存在且无法自动创建：' . $entrance);
        }
        @chmod($target, 0644);
    }

    // ------------------------------------------------------------------
    // 配置写入、备份与回滚
    // ------------------------------------------------------------------

    /**
     * @param array{host:string,port:int,name:string,user:string,pass:string,prefix:string} $db
     */
    private function writeDatabaseConfig(string $path, array $db): bool
    {
        $tpl = $this->app->getBasePath() . 'common' . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'database.tpl';
        if (!is_file($tpl)) {
            return false;
        }
        $content = (string)file_get_contents($tpl);
        // 占位符连同引号一起替换为 PHP 字面量，避免引号/反斜杠破坏配置或注入代码
        $replacements = [
            "'{DB_HOST}'" => var_export($db['host'], true),
            "'{DB_PORT}'" => var_export((string)$db['port'], true),
            "'{DB_NAME}'" => var_export($db['name'], true),
            "'{DB_USER}'" => var_export($db['user'], true),
            "'{DB_PASS}'" => var_export($db['pass'], true),
            "'{DB_PREFIX}'" => var_export($db['prefix'], true),
        ];
        $content = strtr($content, $replacements);
        return $this->writeWithBackup($path, $content);
    }

    private function writeHappyConfig(string $path, string $username, string $entrance): bool
    {
        $tpl = $this->app->getBasePath() . 'common' . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'happy.tpl';
        if (!is_file($tpl)) {
            return false;
        }
        $content = (string)file_get_contents($tpl);
        $content = strtr($content, [
            "'{USERNAME}'" => var_export($username, true),
            "'{ADMIN_ENTRANCE}'" => var_export($entrance, true),
            "'{ENCRYPTION_KEY}'" => var_export(bin2hex(random_bytes(16)), true),
        ]);
        return $this->writeWithBackup($path, $content);
    }

    private function writeWithBackup(string $path, string $content): bool
    {
        if (is_file($path)) {
            $this->backupFile($path);
        }
        return $this->atomicWrite($path, $content);
    }

    private function backupFile(string $path): void
    {
        $dir = $this->backupDir();
        $this->ensureDir($dir);
        @copy($path, $dir . basename($path) . '.bak');
    }

    /**
     * @return string[] 已恢复的文件名
     */
    private function restoreBackups(): array
    {
        $dir = $this->backupDir();
        $restored = [];
        foreach (['database.php', 'happy.php'] as $name) {
            $bak = $dir . $name . '.bak';
            if (!is_file($bak)) {
                continue;
            }
            if ($this->atomicWrite($this->app->getConfigPath() . $name, (string)file_get_contents($bak))) {
                $restored[] = $name;
            }
        }
        $lock = $this->lockPath();
        if (is_file($lock)) {
            @unlink($lock);
        }
        return $restored;
    }

    private function atomicWrite(string $path, string $content): bool
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $tmp = $path . '.tmp' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content, LOCK_EX) === false) {
            return false;
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        @chmod($path, 0644);
        // 安装过程分步跨请求，立即失效 opcache，确保下一请求读到新写入的配置
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
        return true;
    }

    private function clearRuntimeCaches(): void
    {
        // 只清理系统配置缓存，避免误清同一 Redis 实例上其他站点的数据
        try {
            ConfigLogic::clearConfigCache();
        } catch (Throwable $e) {
            $this->log('cache_clear', 'skipped: ' . $e->getMessage());
        }
        // 模板编译缓存：安装页与后台主题在安装后会切换，需重新编译
        $temp = rtrim($this->app->getRuntimePath(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'temp';
        if (is_dir($temp)) {
            foreach (glob($temp . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
                @unlink($file);
            }
        }
    }

    private function log(string $action, string $message): void
    {
        $dir = $this->stateDir();
        $this->ensureDir($dir);
        @file_put_contents(
            $dir . 'install.log',
            sprintf("[%s] %-20s %s\n", date('Y-m-d H:i:s'), $action, str_replace(["\r", "\n"], ' ', $message)),
            FILE_APPEND | LOCK_EX
        );
    }

    // ------------------------------------------------------------------
    // 响应
    // ------------------------------------------------------------------

    private function ok(string $message, array $data = []): Json
    {
        return json([
            'ok' => true,
            'message' => $message,
            'data' => $data,
            'state' => $this->publicState($this->state),
        ]);
    }

    private function fail(string $code, string $message): Json
    {
        return json([
            'ok' => false,
            'code' => $code,
            'message' => $message,
            'state' => $this->publicState($this->state),
        ]);
    }
}
