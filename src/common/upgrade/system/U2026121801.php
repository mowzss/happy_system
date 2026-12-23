<?php
declare(strict_types=1);


namespace app\common\upgrade\system;

use think\facade\Db;

/**
 * 2026-12-18 短信认证配置修正与手机号认证状态字段
 *
 * 1. 修复历史配置名 sms_access_key_id 尾部空格，并补充 Dypnsapi 所需配置项；
 * 2. user_info 增加 mobile_verified / mobile_verified_at，区分"已填手机号"与"已核验手机号"；
 * 3. 幂等：按配置名、列名存在性判断，可重复执行。
 */
class U2026121801
{
    public function run(): void
    {
        $this->fixSmsConfig();
        $this->addMobileVerifiedColumns();

        // 配置变更后清理缓存，避免旧键/旧值继续命中
        try {
            \app\logic\system\ConfigLogic::clearConfigCache();
        } catch (\Throwable $e) {
            // 升级本身不因缓存清理失败而中断
        }
    }

    /**
     * 修正短信配置项
     * @return void
     */
    private function fixSmsConfig(): void
    {
        // MySQL 的 VARCHAR 比较默认忽略尾部空格，必须用 BINARY 才能区分
        $legacy = Db::name('system_config')->whereRaw("BINARY `name` = 'sms_access_key_id '")->find();
        if (!empty($legacy)) {
            $correct = Db::name('system_config')->whereRaw("BINARY `name` = 'sms_access_key_id'")->find();
            if (empty($correct)) {
                // 直接改名，保留原值
                Db::name('system_config')->where('id', $legacy['id'])->update(['name' => 'sms_access_key_id']);
            } else {
                // 新键已存在时删除脏数据，避免后台重复显示
                Db::name('system_config')->where('id', $legacy['id'])->delete();
            }
        }

        $rows = [
            [
                'name' => 'sms_access_key_id',
                'title' => '阿里 AccessKey ID',
                'help' => '号码认证服务（Dypnsapi）的 AccessKey ID',
                'value' => '',
            ],
            [
                'name' => 'sms_access_key_secret',
                'title' => '阿里 AccessKey Secret',
                'help' => '号码认证服务（Dypnsapi）的 AccessKey Secret',
                'value' => '',
            ],
            [
                'name' => 'sms_sign_name',
                'title' => '短信签名',
                'help' => '使用号码认证控制台赠送的签名名称，暂不支持自定义签名',
                'value' => '',
            ],
            [
                'name' => 'sms_code_template',
                'title' => '短信模板 CODE',
                'help' => '使用号码认证控制台赠送的模板 CODE；模板变量须为 code、min，验证码由 ##code## 占位符交由阿里云生成，min 为有效分钟数',
                'value' => '',
            ],
            [
                'name' => 'sms_scheme_name',
                'title' => '认证方案名称',
                'help' => '留空使用默认方案；若控制台创建了方案，发送与核验必须填写同一个方案名称',
                'value' => '',
            ],
            [
                'name' => 'sms_region_id',
                'title' => 'RegionId',
                'help' => '阿里云地域 ID，默认 cn-hangzhou',
                'value' => 'cn-hangzhou',
            ],
            [
                'name' => 'sms_endpoint',
                'title' => 'Endpoint',
                'help' => '号码认证服务接入点，默认 dypnsapi.aliyuncs.com',
                'value' => 'dypnsapi.aliyuncs.com',
            ],
        ];

        $time = time();
        foreach ($rows as $row) {
            $name = $row['name'];
            $exists = Db::name('system_config')->where('name', $name)->find();
            if (empty($exists)) {
                Db::name('system_config')->insert($row + [
                        'type' => 'text',
                        'group_id' => 5,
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
            // 已存在时只修正标题与帮助文案，不覆盖管理员填写的值
            Db::name('system_config')->where('id', $exists['id'])->update([
                'title' => $row['title'],
                'help' => $row['help'],
                'update_time' => $time,
            ]);
        }
    }

    /**
     * 增加手机号认证状态字段
     * @return void
     */
    private function addMobileVerifiedColumns(): void
    {
        $table = Db::name('user_info')->getTable();

        if (empty(Db::query("SHOW COLUMNS FROM `{$table}` LIKE 'mobile_verified'"))) {
            Db::execute("ALTER TABLE `{$table}` ADD COLUMN `mobile_verified` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '手机号是否已核验' AFTER `mobile`");
        }
        if (empty(Db::query("SHOW COLUMNS FROM `{$table}` LIKE 'mobile_verified_at'"))) {
            Db::execute("ALTER TABLE `{$table}` ADD COLUMN `mobile_verified_at` INT(11) DEFAULT NULL COMMENT '手机号核验时间' AFTER `mobile_verified`");
        }
    }
}
