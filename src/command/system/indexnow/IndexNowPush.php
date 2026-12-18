<?php


namespace app\command\system\indexnow;

use happy\admin\libs\extend\RuntimeExtend;
use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\input\Option;
use think\console\Output;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;
use think\facade\Log;

class IndexNowPush extends Command
{
    
    /**
     * @var int[]
     */
    protected array $where = ['status' => 1, 'delete_time' => null];
    /**
     * 域名
     * @var string
     */
    protected string $domain;
    /**
     * @var string
     */
    protected string $jsonField = 'extend->index_now';
    /**
     * @var string
     */
    protected string $upJsonField = 'index_now';
    /**
     * 内容表 IndexNow 生成列可用性缓存：表名 => 列名，null 表示未升级
     * @var array<string, string|null>
     */
    private array $indexNowFlagColumns = [];
    
    protected function configure(): void
    {
        $this->setName('indexnow:push');
        $this->addArgument('module', Argument::OPTIONAL, '模块标记', 'article');
        $this->addOption('num', null, Option::VALUE_OPTIONAL, '默认条数', 1000);
        $this->addOption('domain', null, Option::VALUE_OPTIONAL, 'bing indexNow 域名 参数为pc 或者wap', 'pc');
        $this->setDescription('IndexNow推送');
    }
    
    /**
     * @param Input $input
     * @param Output $output
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    protected function execute(Input $input, Output $output): void
    {
        if (!RuntimeExtend::checkRoute()) {
            Log::error('当前命令【indexnow:push】可执行条件不足-Route');
            $output->error("当前命令【indexnow:push】可执行条件不足-Route");
            return;
        }
        //参数处理
        $module = $input->getArgument('module');
        if (empty($module)) {
            $output->error("没有指定模块");
        }
        $num = (int)$input->getOption('num');
        $domain = $input->getOption('domain');
        if ($domain == 'pc') {
            $this->domain = sys_config('site_domain');
        } else {
            $this->domain = sys_config('site_wap_domain', sys_config('site_domain'));
            $this->jsonField = 'extend->m_index_now';
            $this->upJsonField = 'm_index_now';
        }
        $this->contentPush($module, $num);
    }
    
    /**
     * 推送内容
     * @param string $module 模块
     * @param int $num
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function contentPush(string $module, int $num): void
    {
        $push = new \happy\admin\libs\extend\push\IndexNowPush($this->domain, sys_config('p_index_now.index_key'));
        $model_table = $module . '_model';
        $models = $this->app->db->name($model_table)->where('id', '>', 0)->column('title', 'id');
        foreach ($models as $mid => $model_name) {
            $content_table = $module . '_content_' . $mid;
            $query = $this->app->db->name($content_table);
            $flagColumn = $this->getIndexNowFlagColumn($content_table);
            if ($flagColumn !== null) {
                // 已升级站点：生成列 + (status, delete_time, 生成列, id) 索引，避免 JSON_EXTRACT 全表扫描
                $query = $query->where($this->where)->where($flagColumn, 0);
            } else {
                // 未升级站点回退原 JSON 查询
                $query = $query->json(['extend'])->where($this->where)->where(function ($query) {
                    $query->where($this->jsonField, 0)->whereOr($this->jsonField, null);
                });
            }
            $query->field('id,extend')->chunk($num, function ($data) use ($module, $push, $content_table) {
                $urls = $this->createContentUrl($module, $data);
                $ret = $push->pushUrls($urls);
                if ($ret['code'] == 1) {
                    $this->output->info("推送成功");
                    $this->updateContent($data, $content_table);
                } else {
                    $this->output->error("推送失败" . json_encode($ret));
                }
            });
        }
        $this->output->info('推送完成');
    }

    /**
     * 获取内容表的 IndexNow 生成列（由升级 U2026121803 创建），未升级返回 null
     * @param string $table
     * @return string|null
     */
    private function getIndexNowFlagColumn(string $table): ?string
    {
        if (array_key_exists($table, $this->indexNowFlagColumns)) {
            return $this->indexNowFlagColumns[$table];
        }
        $column = 'extend_' . $this->upJsonField;
        $names = array_map(
            static fn(array $row): string => (string)($row['Field'] ?? $row['FIELD'] ?? ''),
            Db::query("SHOW COLUMNS FROM `{$table}`")
        );

        return $this->indexNowFlagColumns[$table] = in_array($column, $names, true) ? $column : null;
    }

    /**
     * 创建内容链接
     * @param string $module
     * @param $data
     * @return array|string[]
     */
    
    private function createContentUrl(string $module, $data): array
    {
        $urls = [];
        foreach ($data as $value) {
            $urls[] = $this->domain . urls($module . '/details/index', ['id' => $value['id']]);
        }
        return $urls;
    }
    
    /**
     * 更新记录
     * @param $data
     * @param string $content_table
     * @return void
     * @throws DbException
     */
    protected function updateContent($data, string $content_table): void
    {
        foreach ($data as $key => $value) {
            $up_data = [];
            $up_data[$this->jsonField] = 1;
            $this->app->db->name($content_table)
                ->json(['extend'])
                ->where('id', $value['id'])
                ->update($up_data);
            $this->output->info("正在更新数据库记录--[{$value['id']}]成功");
        }
    }
}
