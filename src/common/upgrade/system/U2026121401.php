<?php
declare (strict_types=1);

namespace app\common\upgrade\system;

use think\facade\Db;

/**
 * 2026-12-14 会员投稿开关（按频道 system_config）
 *
 * 为每个已启用且存在 {module}_content 表的 CMS 频道模块补充三项投稿配置：
 * - user_post_enable  投稿总开关（默认 0 关闭）
 * - user_post_audit   是否先审后发（默认 1 开启）
 * - user_post_cids    允许投稿的栏目ID白名单（默认空，表示不允许）
 *
 * 幂等：按 module+name 判断，已存在则跳过；表前缀由 Db::name() 自动适配。
 * 配置缺失时前台一律按未开启/先审后发/无白名单处理，故即使本升级未执行也不影响安全。
 */
class U2026121401
{
    /**
     * 待插入的三项配置定义
     * @var array<string,array{type:string,title:string,options:string,help:string,value:string}>
     */
    private const SETTINGS = [
        'user_post_enable' => [
            'type' => 'switchs',
            'title' => '允许会员投稿',
            'options' => "1|开启\n0|关闭",
            'help' => '开启后会员中心显示投稿入口，会员可向本频道白名单栏目提交内容；关闭或项不存在一律视为关闭',
            'value' => '0',
        ],
        'user_post_audit' => [
            'type' => 'switchs',
            'title' => '会员投稿先审后发',
            'options' => "1|开启\n0|关闭",
            'help' => '开启（默认）时会员投稿进入待审队列（status=0），审核通过后前台可见；关闭则直接发布',
            'value' => '1',
        ],
        'user_post_cids' => [
            'type' => 'text',
            'title' => '会员投稿栏目',
            'options' => '',
            'help' => '允许会员投稿的栏目ID，多个用英文逗号分隔；留空表示不允许向任何栏目投稿',
            'value' => '',
        ],
    ];

    /**
     * 升级入口
     * @return void
     */
    public function run(): void
    {
        $this->ensureUserNav();
        $modules = Db::name('system_module')->where('status', 1)->column('dir');
        if (empty($modules)) {
            return;
        }

        foreach ($modules as $module) {
            $module = strtolower(trim((string)$module));
            // 模块dir只允许字母数字下划线，防止异常值拼进表名
            if ($module === '' || $module === 'system' || !preg_match('/^[a-z][a-z0-9_]*$/', $module)) {
                continue;
            }
            // 仅处理真正的内容频道（存在 {module}_content 主表），表前缀由 Db::name 自动适配
            try {
                Db::name($module . '_content')->limit(1)->column('id');
            } catch (\Throwable $e) {
                continue;
            }

            $groupId = $this->resolveGroupId($module);
            if (empty($groupId)) {
                continue;
            }

            foreach (self::SETTINGS as $name => $setting) {
                $exists = Db::name('system_config')
                    ->where('module', $module)
                    ->where('name', $name)
                    ->count();
                if ($exists) {
                    continue;
                }
                Db::name('system_config')->insert([
                    'name' => $name,
                    'type' => $setting['type'],
                    'title' => $setting['title'],
                    'group_id' => $groupId,
                    'options' => $setting['options'],
                    'help' => $setting['help'],
                    'value' => $setting['value'],
                    'module' => $module,
                    'status' => 1,
                    'create_time' => time(),
                    'update_time' => time(),
                ]);
            }
        }
    }

    /**
     * 幂等补充用户中心侧栏入口：我的投稿 / 我的收藏
     * 挂在「个人信息」父节点（dir=pc_user, url=#）下
     * @return void
     */
    protected function ensureUserNav(): void
    {
        $parentId = (int)Db::name('system_nav')
            ->where('dir', 'pc_user')->where('url', '#')->value('id');
        if ($parentId <= 0) {
            return;
        }
        $items = [
            ['title' => '我的投稿', 'url' => 'user/post/index', 'list' => 50],
            ['title' => '我的收藏', 'url' => 'user/fav/index', 'list' => 40],
        ];
        foreach ($items as $item) {
            $exists = Db::name('system_nav')
                ->where('dir', 'pc_user')->where('url', $item['url'])->count();
            if ($exists) {
                continue;
            }
            Db::name('system_nav')->insert([
                'pid' => $parentId,
                'title' => $item['title'],
                'icon' => '',
                'dir' => 'pc_user',
                'url' => $item['url'],
                'target' => '_self',
                'node' => '',
                'params' => '',
                'type' => 2,
                'class' => '',
                'list' => $item['list'],
                'status' => 1,
            ]);
        }
    }

    /**
     * 解析模块配置分组ID：优先已有分组，其次创建一个
     * @param string $module
     * @return int
     */
    protected function resolveGroupId(string $module): int
    {
        $groupId = (int)Db::name('system_config_group')->where('module', $module)->order('id', 'asc')->value('id');
        if ($groupId > 0) {
            return $groupId;
        }
        return (int)Db::name('system_config_group')->insertGetId([
            'title' => '会员投稿',
            'sys_show' => '0',
            'module' => $module,
            'status' => '1',
        ]);
    }
}
