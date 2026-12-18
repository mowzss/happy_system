<?php
declare(strict_types=1);


namespace app\common\upgrade\system;

use think\facade\Db;

/**
 * 2026-12-18 第三方登录（OAuth）配置与 user_oauth 表完善
 *
 * 1. 新增「第三方登录」配置分组及 QQ / 微信小程序配置行（历史 install.sql 完全缺失，入口永不显示）；
 * 2. user_oauth 增加 unionid / nickname / avatar，修正小程序登录写入 unionid 但表无列的问题；
 * 3. 为 type+openid 增加唯一索引，避免重复绑定同一第三方账号；
 * 4. 幂等：按分组名、配置名、列名、索引名判断，可重复执行，不覆盖管理员已填值。
 */
class U2026121802
{
    public function run(): void
    {
        $this->ensureConfigs();
        $this->ensureNav();
        $this->ensureColumns();
        $this->ensureIndexes();

        try {
            \app\logic\system\ConfigLogic::clearConfigCache();
        } catch (\Throwable $e) {
            // 升级本身不因缓存清理失败而中断
        }
    }

    /**
     * 配置分组 + 配置项
     * @return void
     */
    private function ensureConfigs(): void
    {
        $group = Db::name('system_config_group')->where('title', '第三方登录')->find();
        if (!empty($group)) {
            $group_id = (int)$group['id'];
        } else {
            $occupied = Db::name('system_config_group')->where('id', 11)->find();
            $group_id = empty($occupied) ? 11 : (int)Db::name('system_config_group')->max('id') + 1;
            Db::name('system_config_group')->insert([
                'id' => $group_id,
                'title' => '第三方登录',
                'sys_show' => 1,
                'module' => 'system',
                'status' => 1,
            ]);
        }

        $time = time();
        $rows = [
            [
                'name' => 'oauth_qq_appid',
                'title' => 'QQ AppID',
                'help' => 'QQ 互联应用的 AppID，留空则不展示 QQ 登录入口',
                'value' => '',
            ],
            [
                'name' => 'oauth_qq_appkey',
                'title' => 'QQ AppKey',
                'help' => 'QQ 互联应用的 AppKey',
                'value' => '',
            ],
            [
                'name' => 'oauth_qq_redirect_uri',
                'title' => 'QQ 回调地址',
                'help' => '需与 QQ 互联后台登记的回调地址完全一致；留空则自动使用「网站域名 + /oauth/qq.html」',
                'value' => '',
            ],
            [
                'name' => 'oauth_wxxcx_appid',
                'title' => '微信小程序 AppID',
                'help' => '微信小程序 AppID，用于小程序 code 换取 openid',
                'value' => '',
            ],
            [
                'name' => 'oauth_wxxcx_appsecret',
                'title' => '微信小程序 AppSecret',
                'help' => '微信小程序 AppSecret，请勿对外泄露',
                'value' => '',
            ],
        ];

        foreach ($rows as $row) {
            // BINARY 避免 VARCHAR 尾部空格造成的误判
            $exists = Db::name('system_config')
                ->whereRaw('BINARY `name` = ?', [$row['name']])
                ->find();
            if (empty($exists)) {
                Db::name('system_config')->insert($row + [
                        'type' => 'text',
                        'group_id' => $group_id,
                        'options' => '',
                        'extend' => '',
                        'list' => 0,
                        'module' => 'system',
                        'status' => 1,
                        'create_time' => $time,
                        'update_time' => $time,
                    ]);
                continue;
            }
            // 已存在只修正分组与文案，不覆盖管理员填写的值
            Db::name('system_config')->where('id', $exists['id'])->update([
                'group_id' => $group_id,
                'title' => $row['title'],
                'help' => $row['help'],
                'update_time' => $time,
            ]);
        }
    }

    /**
     * 用户中心「第三方账号」菜单
     * @return void
     */
    private function ensureNav(): void
    {
        $exists = Db::name('system_nav')->where('dir', 'pc_user')->where('node', 'user/index/oauth')->find();
        if (!empty($exists)) {
            return;
        }
        $parent = Db::name('system_nav')->where('dir', 'pc_user')->where('pid', 0)->find();
        if (empty($parent)) {
            return;
        }
        $id = (int)Db::name('system_nav')->max('id') + 1;
        Db::name('system_nav')->insert([
            'id' => $id,
            'pid' => (int)$parent['id'],
            'title' => '第三方账号',
            'icon' => '',
            'dir' => 'pc_user',
            'url' => '',
            'target' => '',
            'node' => 'user/index/oauth',
            'params' => '',
            'type' => 1,
            'class' => '',
            'list' => 30,
            'status' => 1,
            'active' => null,
        ]);
    }

    /**
     * user_oauth 新列
     * @return void
     */
    private function ensureColumns(): void
    {
        $table = Db::name('user_oauth')->getTable();
        $columns = [
            'unionid' => "ALTER TABLE `{$table}` ADD COLUMN `unionid` VARCHAR(64) NOT NULL DEFAULT '' COMMENT '第三方统一ID' AFTER `openid`",
            'nickname' => "ALTER TABLE `{$table}` ADD COLUMN `nickname` VARCHAR(64) NOT NULL DEFAULT '' COMMENT '第三方昵称' AFTER `unionid`",
            'avatar' => "ALTER TABLE `{$table}` ADD COLUMN `avatar` VARCHAR(500) NOT NULL DEFAULT '' COMMENT '第三方头像' AFTER `nickname`",
        ];
        foreach ($columns as $name => $sql) {
            if (empty(Db::query("SHOW COLUMNS FROM `{$table}` LIKE '{$name}'"))) {
                Db::execute($sql);
            }
        }
    }

    /**
     * user_oauth 索引
     * @return void
     */
    private function ensureIndexes(): void
    {
        $table = Db::name('user_oauth')->getTable();
        $indexes = Db::query("SHOW INDEX FROM `{$table}`");
        $names = array_map(static fn($idx) => strtolower((string)($idx['Key_name'] ?? '')), $indexes);

        if (!in_array('uk_type_openid', $names, true)) {
            // 存在重复绑定时无法建唯一索引：保留数据，跳过索引，避免升级中断
            $dup = Db::query("SELECT `type`, `openid`, COUNT(*) AS c FROM `{$table}` GROUP BY `type`, `openid` HAVING c > 1 LIMIT 1");
            if (empty($dup)) {
                Db::execute("ALTER TABLE `{$table}` ADD UNIQUE KEY `uk_type_openid` (`type`, `openid`)");
            }
        }
        if (!in_array('idx_type_unionid', $names, true)) {
            Db::execute("ALTER TABLE `{$table}` ADD KEY `idx_type_unionid` (`type`, `unionid`)");
        }
    }
}
