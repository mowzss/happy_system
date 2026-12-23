<?php
declare (strict_types=1);

namespace app\home\user;

use app\common\controllers\BaseUser;
use app\model\user\UserInfo;
use happy\admin\libs\Forms;
use happy\admin\libs\helper\CodeHelper;
use mowzs\cms\logic\ContentBaseLogic;
use mowzs\cms\traits\ContentFormTrait;
use think\db\exception\DbException;
use think\facade\Db;
use think\template\exception\TemplateNotFoundException;
use Throwable;

/**
 * 会员投稿
 *
 * 频道开关、审核开关来自 system_config（{module}.user_post_enable / user_post_audit）；
 * 投稿资格下沉到栏目自身：{module}_column.extend JSON 中的 allow_post=1 才允许投稿：
 * - 配置项不存在一律按未开启处理（enable=0 / audit=1）
 * - 栏目 extend 缺失或 allow_post 非 1 一律拒绝投稿
 * - 仅允许编辑/删除本人且 status=0（未审）的内容
 * - uid/status/mid/module 全部服务端强制，绝不接受前端指定
 */
class Post extends BaseUser
{
    use ContentFormTrait;

    /** @var array 表单定义（供 ContentFormTrait 写入） */
    protected array $forms = ['fields' => []];
    /** @var array 搜索定义（投稿模式不使用，仅为 trait 兼容保留） */
    protected array $search = [];
    /** @var array 列表定义（投稿模式不使用，仅为 trait 兼容保留） */
    protected array $tables = [];
    /** @var int 当前模型ID */
    protected int $mid = 0;
    /** @var array|null 模型选项缓存 */
    protected ?array $modelOptionsCache = null;
    /** @var mixed 字段模型（Db 查询器，投稿模式按 module 动态设置） */
    protected mixed $fieldModel;
    /** @var mixed 栏目模型 */
    protected mixed $columnModel;
    /** @var mixed 模型定义模型 */
    protected mixed $modelModel;

    /** @var array 当前频道上下文 */
    private array $channel = [];

    /**
     * 会员投稿列表（我的投稿）
     * @return string
     */
    public function index(): string
    {
        $uid = (int)$this->user['id'];
        $channels = $this->enabledChannels();
        $rows = [];
        foreach ($channels as $module => $meta) {
            try {
                $items = Db::name($module . '_content')
                    ->field('id,cid,mid,title,status,create_time,update_time')
                    ->where('uid', $uid)
                    ->order('create_time', 'desc')
                    ->limit(200)
                    ->select()
                    ->toArray();
            } catch (DbException $e) {
                continue;
            }
            // sites 频道认证状态存于 sites_content_{mid} 分表（主表 cert_* 不会同步更新），
            // 按 mid 分组一次取回，供投稿列表渲染认证入口。
            $certMap = [];
            if ($module === 'sites' && !empty($items)) {
                $idsByMid = [];
                foreach ($items as $it) {
                    $idsByMid[(int)$it['mid']][] = (int)$it['id'];
                }
                foreach ($idsByMid as $mid => $ids) {
                    if ($mid <= 0 || empty($ids)) {
                        continue;
                    }
                    try {
                        $certRows = Db::name('sites_content_' . $mid)
                            ->whereIn('id', $ids)
                            ->field('id,cert_status,cert_uid')
                            ->select()
                            ->toArray();
                    } catch (DbException $e) {
                        continue;
                    }
                    foreach ($certRows as $cr) {
                        $certMap[(int)$cr['id']] = [
                            'status' => (int)($cr['cert_status'] ?? 0),
                            'uid' => (int)($cr['cert_uid'] ?? 0),
                        ];
                    }
                }
            }
            foreach ($items as $item) {
                $item['module'] = $module;
                $item['module_title'] = $meta['title'];
                // 前台内容详情统一由各模块 Details 控制器承载，与 ContentBaseLogic::getInfo() 的
                // canonical URL 保持一致：hurl("{module}/details/index", ['id'=>...])
                // 不能用 {module}/content/index —— 各模块并无 Content 控制器。
                $item['content_url'] = (string)hurl("{$module}/details/index", ['id' => (int)$item['id']]);
                $item['status_text'] = match ((int)$item['status']) {
                    0 => '审核中',
                    1 => '已通过',
                    2 => '已推荐',
                    default => '未知',
                };
                $item['create_time_text'] = date('Y-m-d H:i:s', (int)$item['create_time']);
                // 认证入口（仅 sites 频道）：以分表状态为准，避免展示无效链接
                $item['cert_status'] = 0;
                $item['cert_text'] = '';
                $item['cert_url'] = '';
                if ($module === 'sites') {
                    $cert = $certMap[(int)$item['id']] ?? ['status' => 0, 'uid' => 0];
                    $item['cert_status'] = $cert['status'];
                    if ($cert['status'] === 2) {
                        $item['cert_text'] = '已认证';
                    } elseif ($cert['status'] === 1) {
                        if ($cert['uid'] === $uid) {
                            $item['cert_text'] = '查看验证';
                            $item['cert_url'] = (string)urls('user/certify/verify', ['id' => $item['id']]);
                        } else {
                            $item['cert_text'] = '他人认证中';
                        }
                    } else {
                        $item['cert_text'] = '认领网站';
                        $item['cert_url'] = (string)urls('user/certify/apply', ['id' => $item['id']]);
                    }
                }
                $rows[] = $item;
            }
        }
        usort($rows, fn ($a, $b) => (int)$b['create_time'] <=> (int)$a['create_time']);
        $this->assign([
            'list' => $rows,
            'channels' => $channels,
        ]);
        try {
            return $this->fetch();
        } catch (TemplateNotFoundException $e) {
            return $this->fetch('common/page_table');
        }
    }

    /**
     * 新增投稿
     * @param string $module 频道标识
     * @param int $cid 栏目ID
     * @return string|void
     */
    public function add(string $module = '', int $cid = 0)
    {
        $gate = $this->mobileVerifyGate();
        if ($gate !== null) {
            return $gate;
        }

        $module = $module !== '' ? $module : (string)$this->request->param('module', '');
        $cid = $cid ?: (int)$this->request->param('cid', 0);

        if ($this->request->isPost()) {
            $this->handleSave($module, 0);
            return;
        }

        if ($module === '' || $cid <= 0) {
            // 展示可投稿频道/栏目选择
            $this->assign(['channels' => $this->enabledChannels()]);
            return $this->fetch('choose');
        }

        $this->initChannel($module, $cid);
        $this->channel['active_cid'] = $cid;
        $formsHtml = $this->renderForm([]);
        $this->assign([
            'module' => $module,
            'cid' => $cid,
            'channels' => $this->enabledChannels(),
            'forms_html' => $formsHtml,
        ]);
        return $this->fetch();
    }

    /**
     * 编辑投稿（仅未审、仅本人）
     * @param string $module
     * @param int $id
     * @return string|void
     */
    public function edit(string $module = '', int $id = 0)
    {
        $gate = $this->mobileVerifyGate();
        if ($gate !== null) {
            return $gate;
        }

        $module = $module !== '' ? $module : (string)$this->request->param('module', '');
        $id = $id ?: (int)$this->request->param('id', 0);
        if ($module === '' || $id <= 0) {
            $this->error('参数错误');
        }

        $info = $this->loadOwnPost($module, $id);
        if ((int)$info['status'] !== 0) {
            $this->error('已审核内容不支持自助编辑，请联系管理员');
        }

        if ($this->request->isPost()) {
            $this->handleSave($module, $id);
            return;
        }

        $this->initChannel($module, (int)$info['cid']);
        $this->channel['active_cid'] = (int)$info['cid'];
        $formsHtml = $this->renderForm($info);
        $this->assign([
            'module' => $module,
            'cid' => (int)$info['cid'],
            'id' => $id,
            'forms_html' => $formsHtml,
        ]);
        return $this->fetch();
    }

    /**
     * 删除投稿（仅未审、仅本人，逻辑删除）
     * @param string $module
     * @param int $id
     * @return void
     */
    public function del(string $module = '', int $id = 0): void
    {
        $module = $module !== '' ? $module : (string)$this->request->param('module', '');
        $id = $id ?: (int)$this->request->param('id', 0);
        if ($module === '' || $id <= 0) {
            $this->error('参数错误');
        }
        $info = $this->loadOwnPost($module, $id);
        if ((int)$info['status'] !== 0) {
            $this->error('已审核内容不能删除');
        }
        try {
            ContentBaseLogic::instance()->setModule($module)->del([
                'id' => $id,
                'mid' => (int)$info['mid'],
            ]);
            $this->success('删除成功');
        } catch (Throwable $e) {
            $this->error('删除失败：' . $e->getMessage());
        }
    }

    /**
     * 保存投稿（新增/编辑共用）
     * @param string $module
     * @param int $id 0=新增
     * @return void
     */
    private function handleSave(string $module, int $id): void
    {
        // POST 分支直接拦截（mobileVerifyGate 调用 error 中断），防止绕过页面直接提交
        $this->mobileVerifyGate();
        if ($module === '') {
            $this->error('投稿频道不能为空');
        }
        $data = $this->request->post();
        $cid = (int)($data['cid'] ?? 0);
        if ($cid <= 0) {
            $this->error('请选择栏目');
        }

        $this->initChannel($module, $cid);
        unset($data['module'], $data['uid'], $data['status'], $data['id']);

        // 服务端强制字段
        $data['cid'] = $cid;
        $data['mid'] = $this->mid;
        $data['uid'] = (int)$this->user['id'];
        // 编辑仅针对未审内容，保持待审状态；不因后台审核开关变化而自动通过（防止绕过审核）
        $data['status'] = $id > 0 ? 0 : ((int)sys_config($module . '.user_post_audit', 1) === 1 ? 0 : 1);
        $data['update_time'] = time();
        $data['create_time'] = $data['create_time'] ?? time();

        // 说明：后台的 ContentSaveFilterUtil 依赖 request->layer() 作为内容频道，
        // 而会员投稿运行在 user 层，直接调用会把配置/TAG 逻辑指向错误的模块。
        // 投稿表单已剔除后台专属的 tag 字段，富文本由编辑器保证，故此处不复用该过滤器。

        // 必填校验（基于投稿表单字段）
        $required = [];
        foreach ($this->forms['fields'] as $field) {
            if (!empty($field['required']) && isset($field['name'])) {
                $required[$field['name']] = $field['label'] ?? $field['name'];
            }
        }
        foreach ($required as $name => $label) {
            $value = $data[$name] ?? null;
            if ($value === null || (is_string($value) && trim($value) === '') || (is_array($value) && $value === [])) {
                $this->error($label . '不能为空');
            }
        }

        try {
            $service = ContentBaseLogic::instance()->setModule($module);
            if ($id > 0) {
                $data['id'] = $id;
                $service->editContent($data);
            } else {
                $data['id'] = CodeHelper::timestampBasedId();
                $data['list'] = time();
                $service->addContent($data);
            }
        } catch (Throwable $e) {
            $this->error(($id > 0 ? '修改' : '投稿') . '失败：' . $e->getMessage());
        }
        $this->success($id > 0 ? '修改成功，请等待审核' : '投稿成功，请等待审核', '', (string)urls('user/post/index'));
    }

    /**
     * 手机号认证拦截：覆盖选择频道、新增、编辑与提交保存全部投稿入口。
     * 以数据库 mobile_verified 为准（需同时存在 mobile），避免旧会话缺字段或前端伪造；
     * GET 返回用户中心风格的拦截提示页，POST 直接 error 中断。
     *
     * @return string|null 未认证时返回提示页渲染结果，已认证返回 null
     */
    private function mobileVerifyGate(): ?string
    {
        $row = UserInfo::where('id', (int)$this->user['id'])
            ->field('mobile,mobile_verified')->find();
        if ($row && !empty($row['mobile']) && (int)$row['mobile_verified'] === 1) {
            return null;
        }
        if ($this->request->isPost()) {
            $this->error('请先完成手机号认证后再投稿');
        }
        $mobile = (string)($row['mobile'] ?? '');
        $this->assign([
            'mobile' => $mobile,
            'mobile_mask' => $mobile !== '' ? substr($mobile, 0, 3) . '****' . substr($mobile, -4) : '',
        ]);
        try {
            return $this->fetch('mobile_required');
        } catch (TemplateNotFoundException $e) {
            // 兼容未部署新模板的站点
            $this->error('请先完成手机号认证后再投稿');
        }
    }

    /**
     * 初始化频道上下文：校验开关/白名单并配置 trait 所需的模型查询器
     * @param string $module
     * @param int $cid
     * @return void
     */
    private function initChannel(string $module, int $cid): void
    {
        $channel = $this->resolveChannel($module, $cid);
        $this->channel = $channel;
        $this->mid = (int)$channel['mid'];
        // 投稿模式使用 Db 查询器，extend 由 trait 的 getFieldData 统一解码
        $this->fieldModel = Db::name($module . '_field');
        $this->columnModel = Db::name($module . '_column');
        $this->modelModel = Db::name($module . '_model');
        $this->modelOptionsCache = null;
        // 构建投稿表单字段（只含 add.is_show=1 的字段，cid 限制白名单）
        $this->getFormsField($this->mid, true, $channel['cids']);
    }

    /**
     * 校验频道开关 + 栏目投稿资格（栏目 extend.allow_post），反查 mid
     * @param string $module
     * @param int $cid
     * @return array{mid:int,cids:array,title:string}
     */
    private function resolveChannel(string $module, int $cid): array
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $module)) {
            $this->error('频道标识不合法');
        }
        if ((int)sys_config($module . '.user_post_enable', 0) !== 1) {
            $this->error('该频道未开放投稿');
        }
        $column = Db::name($module . '_column')->where('id', $cid)->field('mid,extend')->find();
        if (empty($column)) {
            $this->error('栏目不存在');
        }
        if (!$this->columnAllowsPost($column['extend'] ?? '')) {
            $this->error('该栏目不允许投稿');
        }
        $mid = $column['mid'];
        if (empty($mid)) {
            $this->error('栏目未设置所属模型');
        }
        $title = Db::name('system_module')->where('dir', $module)->value('title') ?: $module;
        // cids 保留为「本频道允许投稿的栏目ID」供 trait 收敛表单字段，此处只需包含当前 cid
        return ['module' => $module, 'mid' => (int)$mid, 'cids' => [$cid], 'title' => (string)$title];
    }

    /**
     * 合并字段定义（ContentFormTrait 的宿主契约方法）
     *
     * 与后台 CrudTrait::mergeFields 行为一致：按指定键，同名覆盖、异名追加。
     * 后台 ContentAdmin 因同时 use CrudTrait 而自带此方法；会员投稿的 Post 只 use
     * ContentFormTrait，需自行提供，否则表单字段合并时触发 undefined method。
     *
     * @param array $existing_fields
     * @param array $new_fields
     * @param string $key
     * @return array
     */
    protected function mergeFields(array $existing_fields, array $new_fields, string $key = 'name'): array
    {
        $field_map = [];
        foreach ($existing_fields as $index => $field) {
            $field_map[$field[$key]] = $index;
        }
        foreach ($new_fields as $new_field) {
            if (isset($field_map[$new_field[$key]])) {
                $index = $field_map[$new_field[$key]];
                $existing_fields[$index] = array_merge($existing_fields[$index], $new_field);
            } else {
                $existing_fields[] = $new_field;
            }
        }
        return $existing_fields;
    }

    /**
     * 判断栏目扩展配置是否允许投稿
     * @param mixed $raw 栏目 extend（数组或JSON字符串）
     * @return bool
     */
    private function columnAllowsPost(mixed $raw): bool
    {
        if (is_array($raw)) {
            $extend = $raw;
        } elseif (is_string($raw) && $raw !== '') {
            $extend = json_decode($raw, true);
        } else {
            $extend = [];
        }
        return is_array($extend) && (int)($extend['allow_post'] ?? 0) === 1;
    }

    /**
     * 读取本人投稿记录（校验归属）
     * @param string $module
     * @param int $id
     * @return array
     */
    private function loadOwnPost(string $module, int $id): array
    {
        $info = ContentBaseLogic::instance()->setModule($module)->getInfo($id);
        if (empty($info)) {
            $this->error('内容不存在');
        }
        if ((int)($info['uid'] ?? 0) !== (int)$this->user['id']) {
            $this->error('无权操作他人内容');
        }
        return $info;
    }

    /**
     * 渲染投稿表单
     * @param array $values
     * @return string
     */
    private function renderForm(array $values): string
    {
        if (empty($this->forms['fields'])) {
            $this->error('该模型未配置可投稿字段');
        }
        $id = (int)($values['id'] ?? 0);
        $action = (string)urls($id > 0 ? 'user/post/edit' : 'user/post/add', [
            'module' => $this->channel['module'] ?? '',
            $id > 0 ? 'id' : 'cid' => $id > 0 ? $id : (int)($this->channel['active_cid'] ?? 0),
        ]);
        $forms = Forms::instance()
            ->setAction($action)
            ->setValue($values + ['mid' => $this->mid, 'cid' => $this->channel['cids'][0] ?? 0]);
        return (string)$forms->render($this->forms['fields'], '', 'code');
    }

    /**
     * 已开放投稿的频道列表
     * @return array
     */
    private function enabledChannels(): array
    {
        $modules = Db::name('system_module')->where('status', 1)->column('title', 'dir');
        $result = [];
        foreach ($modules as $dir => $title) {
            $dir = (string)$dir;
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $dir)) {
                continue;
            }
            if ((int)sys_config($dir . '.user_post_enable', 0) !== 1) {
                continue;
            }
            // 投稿资格以栏目 extend.allow_post 为准（取代旧全局白名单 user_post_cids）。
            // JSON 列无法用普通 where 高效过滤，栏目量最多数百条，取回后在 PHP 侧判断。
            $columnRows = Db::name($dir . '_column')
                ->field('id,pid,title,mid,extend')->order('pid', 'asc')->order('id', 'asc')->select()->toArray();
            $allowed = [];
            foreach ($columnRows as $col) {
                // 只列内容栏目（mid>0），与后台表单 extend[allow_post] 的收敛规则一致
                if ((int)($col['mid'] ?? 0) <= 0 || !$this->columnAllowsPost($col['extend'] ?? '')) {
                    continue;
                }
                $allowed[(int)$col['id']] = true;
            }
            if (empty($allowed)) {
                continue;
            }
            // 按 pid 展开为带层级的扁平列表：不可投稿的父栏目保留为分组节点（灰显不可点）
            $result[$dir] = [
                'title' => $title,
                'columns' => $this->buildColumnTreeRows($columnRows, $allowed, $dir),
            ];
        }
        return $result;
    }

    /**
     * 把栏目按 pid 展开为带层级的扁平列表（深度优先）。
     * 不可投稿节点保留用于展示层级，但 can_post=false、url 为空。
     */
    private function buildColumnTreeRows(array $rows, array $allowed, string $dir): array
    {
        $children = [];
        foreach ($rows as $row) {
            $children[(int)($row['pid'] ?? 0)][] = $row;
        }
        $list = [];
        $emitted = [];
        $walk = function (int $pid, int $level) use (&$walk, &$list, &$emitted, $children, $allowed, $dir): void {
            foreach ($children[$pid] ?? [] as $row) {
                $id = (int)($row['id'] ?? 0);
                // 跳过自引用/非法节点，避免父栏目数据异常时死循环
                if ($id <= 0 || $id === $pid) {
                    continue;
                }
                $emitted[$id] = true;
                $canPost = isset($allowed[$id]);
                // 有子栏目的节点一律作为分组标题独占一行（即便自身可投稿），
                // 否则父栏目会与子栏目一起顺排，层级信息丢失。
                $hasChildren = !empty($children[$id]);
                $list[] = [
                    'module' => $dir,
                    'cid' => $id,
                    'title' => (string)($row['title'] ?? ''),
                    'pad' => 12 + $level * 22,
                    'prefix' => ($level > 0) ? str_repeat('　', $level - 1) . '└ ' : '',
                    'is_group' => $hasChildren || !$canPost,
                    'can_post' => $canPost,
                    'url' => $canPost ? (string)urls('user/post/add', ['module' => $dir, 'cid' => $id]) : '',
                ];
                $walk($id, $level + 1);
            }
        };
        $walk(0, 0);
        // 兜底：pid 指向不存在父节点的孤儿栏目
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0 || isset($emitted[$id]) || !isset($allowed[$id])) {
                continue;
            }
            $list[] = [
                'module' => $dir,
                'cid' => $id,
                'title' => (string)($row['title'] ?? ''),
                'pad' => 12,
                'prefix' => '',
                'is_group' => false,
                'can_post' => true,
                'url' => (string)urls('user/post/add', ['module' => $dir, 'cid' => $id]),
            ];
        }
        return $list;
    }
}
