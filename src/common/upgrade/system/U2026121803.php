<?php
declare(strict_types=1);


namespace app\common\upgrade\system;

use think\facade\Db;

/**
 * 2026-12-18 蜘蛛日志索引与 IndexNow 标记生成列
 *
 * 1. system_spider_logs：
 *    - 补齐 create_time 索引（历史手工加的站点已有，干净安装缺失），清理/按天查询走区间；
 *    - 增加 (name, create_time, url) 覆盖索引，后台按天按蜘蛛聚合统计不再整表扫 name 索引；
 *    - 注意：一次删几十万行的清理仍会慢，需配合分批删除，索引只负责定位。
 * 2. 内容表（{module}_content_{N}）：
 *    - IndexNow 推送把 extend->index_now / extend->m_index_now 放在 WHERE 里做 JSON_EXTRACT，
 *      无法走索引，改为虚拟生成列 extend_index_now / extend_m_index_now，
 *      并建立 (status, delete_time, 生成列, id) 复合索引；
 *    - 生成列表达式在 MySQL 5.7.44 / 8.0 均可用（5.7 原生不支持直接对 JSON 建索引，
 *      生成列 + 索引是 5.7 的标准做法）；
 *    - 执行前校验 extend 列数据必须全为合法 JSON（含空串视为非法），否则跳过该表，
 *      避免生成列在 ALTER 或后续写入时报错。
 * 3. 幂等：按索引列序列、列名存在性判断，可重复执行。
 */
class U2026121803
{
    /**
     * 需要补充的 IndexNow 标记列（生成列名 => extend 内的 JSON 键）
     * @var array<string, string>
     */
    private const INDEX_NOW_FLAGS = [
        'extend_index_now' => 'index_now',
        'extend_m_index_now' => 'm_index_now',
    ];

    public function run(): void
    {
        $this->ensureSpiderLogIndexes();
        $this->ensureIndexNowColumns();
    }

    /**
     * 蜘蛛日志表索引
     * @return void
     */
    private function ensureSpiderLogIndexes(): void
    {
        $table = Db::name('system_spider_logs')->getTable();
        if (empty($this->getTableColumns($table))) {
            return;
        }

        $indexes = $this->getIndexColumns($table);
        $hasCreateTime = false;
        $hasNameTime = false;
        foreach ($indexes as $columns) {
            if (!empty($columns) && $columns[0] === 'create_time') {
                $hasCreateTime = true;
            }
            if (count($columns) >= 2 && $columns[0] === 'name' && $columns[1] === 'create_time') {
                $hasNameTime = true;
            }
        }

        if (!$hasCreateTime) {
            Db::execute("ALTER TABLE `{$table}` ADD INDEX `idx_spider_logs_create_time` (`create_time`)");
        }
        if (!$hasNameTime) {
            // 覆盖索引：COUNT(DISTINCT url) 无需回表，按时间区间只扫索引
            Db::execute("ALTER TABLE `{$table}` ADD INDEX `idx_spider_logs_name_time_url` (`name`, `create_time`, `url`)");
        }
    }

    /**
     * 表字段集合（字段名作为键）
     * @param string $table
     * @return array<string, bool>
     */
    private function getTableColumns(string $table): array
    {
        $map = [];
        foreach (Db::query("SHOW COLUMNS FROM `{$table}`") as $row) {
            $field = (string)($row['Field'] ?? $row['FIELD'] ?? '');
            if ($field !== '') {
                $map[$field] = true;
            }
        }

        return $map;
    }

    /**
     * 索引名 => 按 Seq_in_index 排好序的列名列表
     * @param string $table
     * @return array<string, string[]>
     */
    private function getIndexColumns(string $table): array
    {
        $map = [];
        foreach (Db::query("SHOW INDEX FROM `{$table}`") as $row) {
            $key = (string)($row['Key_name'] ?? $row['KEY_NAME'] ?? '');
            $seq = (int)($row['Seq_in_index'] ?? $row['SEQ_IN_INDEX'] ?? 0);
            $col = (string)($row['Column_name'] ?? $row['COLUMN_NAME'] ?? '');
            if ($key !== '' && $col !== '') {
                $map[$key][$seq] = $col;
            }
        }
        foreach ($map as &$columns) {
            ksort($columns);
            $columns = array_values($columns);
        }
        unset($columns);

        return $map;
    }

    /**
     * 内容表 IndexNow 生成列与索引
     * @return void
     */
    private function ensureIndexNowColumns(): void
    {
        $tables = Db::query(
            "SELECT `TABLE_NAME` AS `table_name` FROM information_schema.COLUMNS
             WHERE `TABLE_SCHEMA` = DATABASE() AND `COLUMN_NAME` = 'extend'"
        );
        foreach ($tables as $row) {
            $table = (string)($row['table_name'] ?? $row['TABLE_NAME'] ?? '');
            // 只处理 {module}_content_{N} 这类内容分表；排除 _1s 副本表与主表
            if ($table === '' || !preg_match('/_content_\d+$/', $table)) {
                continue;
            }
            $columns = $this->getTableColumns($table);
            if (empty($columns['id']) || empty($columns['status']) || empty($columns['delete_time'])) {
                continue;
            }
            // 生成列表达式遇到非法 JSON（含空串）会直接报错，脏数据表整体跳过
            $invalid = (int)(Db::query(
                "SELECT COUNT(*) AS `c` FROM `{$table}`
                 WHERE `extend` IS NOT NULL AND (`extend` = '' OR JSON_VALID(`extend`) = 0)"
            )[0]['c'] ?? 0);
            if ($invalid > 0) {
                continue;
            }

            $indexes = $this->getIndexColumns($table);
            foreach (self::INDEX_NOW_FLAGS as $column => $jsonKey) {
                if (!isset($columns[$column])) {
                    Db::execute(
                        "ALTER TABLE `{$table}` ADD COLUMN `{$column}` TINYINT(1) GENERATED ALWAYS AS (
                            CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(`extend`, '$.{$jsonKey}')) IN ('1', 'true') THEN 1 ELSE 0 END
                        ) VIRTUAL COMMENT 'IndexNow 是否已推送（由 extend.{$jsonKey} 派生）'"
                    );
                }

                $indexName = $column === 'extend_index_now' ? 'idx_indexnow_pc' : 'idx_indexnow_wap';
                if (!isset($indexes[$indexName])) {
                    Db::execute(
                        "ALTER TABLE `{$table}` ADD INDEX `{$indexName}` (`status`, `delete_time`, `{$column}`, `id`)"
                    );
                }
            }
        }
    }
}
