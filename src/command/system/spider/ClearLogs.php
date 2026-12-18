<?php


namespace app\command\system\spider;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

class ClearLogs extends Command
{
    /**
     * 每批删除行数：单条 DELETE 为一个独立事务，避免一次删几十万行造成长事务锁与 IO 突刺
     */
    private const DEFAULT_BATCH = 2000;
    /**
     * 批次间隔毫秒数
     */
    private const DEFAULT_SLEEP_MS = 100;
    
    /**
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('spider:clear-logs')
            ->setDescription('分批清理 spider_logs 表中超过指定天数的数据')
            ->addArgument('days', Argument::OPTIONAL, '保留数据的天数，默认为7天', 7)
            ->addOption('batch', null, Option::VALUE_OPTIONAL, '每批删除条数', self::DEFAULT_BATCH)
            ->addOption('sleep', null, Option::VALUE_OPTIONAL, '批次间隔毫秒数', self::DEFAULT_SLEEP_MS);
    }
    
    /**
     * @param Input $input
     * @param Output $output
     * @return bool|int|null
     */
    protected function execute(Input $input, Output $output): bool|int|null
    {
        // 获取用户输入的天数，默认为7天
        $days = (int)$input->getArgument('days');
        
        // 验证输入的天数是否有效
        if ($days <= 0) {
            $output->writeln("错误：天数必须大于0");
            return false;
        }

        $batch = max(1, (int)$input->getOption('batch'));
        $sleepMs = max(0, (int)$input->getOption('sleep'));

        // 计算指定天数前的时间点（当天 00:00:00 对应的时间戳）
        $cutoffDate = date('Y-m-d', strtotime("-{$days} days"));
        $cutoff = (int)strtotime($cutoffDate);
        $table = Db::name('system_spider_logs')->getTable();
        
        try {
            $start = microtime(true);
            $total = 0;
            $batches = 0;
            // 按 create_time 索引分批删除：每条语句独立提交、及时释放行锁，避免长时间阻塞写入
            do {
                $affected = (int)Db::execute(
                    "DELETE FROM `{$table}` WHERE `create_time` < ? LIMIT {$batch}",
                    [$cutoff]
                );
                $total += $affected;
                $batches++;
                if ($affected >= $batch && $sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }
            } while ($affected >= $batch);

            if ($total > 0) {
                $elapsed = round(microtime(true) - $start, 2);
                $output->writeln("已成功清理了 {$total} 条超过 {$days} 天的蜘蛛日志（保留最近 {$days} 天的数据，分 {$batches} 批，耗时 {$elapsed}s）");
            } else {
                $output->writeln("没有超过 {$days} 天的蜘蛛日志需要清理（保留最近 {$days} 天的数据）");
            }
            return true;
        } catch (\Throwable $e) {
            $output->writeln("清理失败：" . $e->getMessage());
            return false;
        }
    }
}
