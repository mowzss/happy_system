<?php
declare(strict_types=1);


namespace app\logic\user;

use app\model\user\UserFav;
use happy\admin\libs\BaseLogic;
use happy\admin\libs\Exception\LogicException;
use Throwable;

/**
 * 用户收藏逻辑
 *
 * 数据表：{prefix}user_fav
 * 唯一维度：uid + module + mid + content_id
 * status：1 正常 | 0 已删除（逻辑删除，再次收藏时复活原记录，不新增行）
 */
class FavLogic extends BaseLogic
{
    /**
     * 收藏状态：正常
     */
    public const STATUS_NORMAL = 1;

    /**
     * 收藏状态：已删除
     */
    public const STATUS_DELETED = 0;

    /**
     * 结果：首次收藏
     */
    public const RESULT_CREATED = 'created';

    /**
     * 结果：已收藏（重复收藏，不新增）
     */
    public const RESULT_EXISTS = 'exists';

    /**
     * 结果：恢复此前被删除的收藏
     */
    public const RESULT_RESTORED = 'restored';

    /**
     * 结果：取消收藏
     */
    public const RESULT_CANCELED = 'canceled';

    /**
     * 切换收藏状态
     *
     * @param int $uid 用户ID
     * @param string $module 模块标识
     * @param array $content 内容信息，需含 id / mid
     * @return array{status:string, fav:array}
     * @throws LogicException
     * @throws Throwable
     */
    public function toggle(int $uid, string $module, array $content): array
    {
        $where = $this->buildWhere($uid, $module, $content);
        $fav = UserFav::where($where)
            ->where('status', self::STATUS_NORMAL)
            ->findOrEmpty();

        if (!$fav->isEmpty()) {
            $this->cancel($uid, $module, $content);
            return [
                'status' => self::RESULT_CANCELED,
                'fav' => $fav->toArray(),
            ];
        }

        return $this->add($uid, $module, $content);
    }

    /**
     * 构建定位收藏记录的唯一条件
     *
     * @param int $uid
     * @param string $module
     * @param array $content
     * @return array
     * @throws LogicException
     */
    protected function buildWhere(int $uid, string $module, array $content): array
    {
        $module = trim($module);
        if ($uid <= 0) {
            throw new LogicException('用户ID不能为空');
        }
        if ($module === '') {
            throw new LogicException('模块标识不能为空');
        }
        $contentId = (int)($content['id'] ?? 0);
        if ($contentId <= 0) {
            throw new LogicException('内容ID不能为空');
        }

        return [
            'uid' => $uid,
            'module' => $module,
            'mid' => (int)($content['mid'] ?? 0),
            'content_id' => $contentId,
        ];
    }

    /**
     * 取消收藏（逻辑删除）
     *
     * @param int $uid 用户ID
     * @param string $module 模块标识
     * @param array $content 内容信息，需含 id / mid
     * @return bool 是否存在有效收藏并被取消
     * @throws LogicException
     */
    public function cancel(int $uid, string $module, array $content): bool
    {
        $where = $this->buildWhere($uid, $module, $content);
        $where['status'] = self::STATUS_NORMAL;

        $fav = UserFav::where($where)->findOrEmpty();
        if ($fav->isEmpty()) {
            return false;
        }

        $fav->save([
            'status' => self::STATUS_DELETED,
            'update_time' => time(),
        ]);
        return true;
    }

    /**
     * 添加收藏
     *
     * 幂等：同一用户对同一内容重复调用不会产生第二条记录。
     * - 已存在且 status=1：返回 exists
     * - 已存在但 status=0：复活原记录并返回 restored
     * - 不存在：新增并返回 created
     *
     * @param int $uid 用户ID
     * @param string $module 模块标识（如 article）
     * @param array $content 内容信息，需含 id / mid，可选 title / url / cid
     * @return array{status:string, fav:array}
     * @throws LogicException
     * @throws Throwable
     */
    public function add(int $uid, string $module, array $content): array
    {
        $where = $this->buildWhere($uid, $module, $content);
        $payload = $this->buildPayload($content);

        return $this->transaction(function () use ($where, $payload) {
            // 加锁读取，避免并发重复点击时两次查询都判定为「不存在」
            $fav = UserFav::where($where)->lock(true)->findOrEmpty();
            $now = time();

            if (!$fav->isEmpty()) {
                $status = (int)$fav['status'];
                if ($status === self::STATUS_NORMAL) {
                    // 已收藏：仅刷新内容快照，避免标题/链接改名后收藏夹内信息过期
                    $fav->save($payload + ['update_time' => $now]);
                    return [
                        'status' => self::RESULT_EXISTS,
                        'fav' => $fav->toArray(),
                    ];
                }

                // 逻辑删除过的记录：复活，保留原始收藏时间
                $fav->save($payload + [
                        'status' => self::STATUS_NORMAL,
                        'update_time' => $now,
                    ]);
                return [
                    'status' => self::RESULT_RESTORED,
                    'fav' => $fav->toArray(),
                ];
            }

            $fav = UserFav::create($payload + $where + [
                    'create_time' => $now,
                    'update_time' => $now,
                    'status' => self::STATUS_NORMAL,
                ]);
            return [
                'status' => self::RESULT_CREATED,
                'fav' => $fav->toArray(),
            ];
        });
    }

    /**
     * 构建收藏数据快照
     *
     * 注意：user_fav 表无 content_cid 字段，分类信息不入库（如需分类筛选请先升级表结构）。
     *
     * @param array $content
     * @return array
     */
    protected function buildPayload(array $content): array
    {
        return [
            'content_title' => (string)($content['title'] ?? ''),
            'content_url' => (string)($content['url'] ?? ''),
        ];
    }

    /**
     * 是否已收藏
     *
     * @param int $uid 用户ID
     * @param string $module 模块标识
     * @param int $mid 模型ID
     * @param int $contentId 内容ID
     * @return bool
     */
    public function isFav(int $uid, string $module, int $mid, int $contentId): bool
    {
        if ($uid <= 0 || $contentId <= 0) {
            return false;
        }
        return UserFav::where([
                'uid' => $uid,
                'module' => trim($module),
                'mid' => $mid,
                'content_id' => $contentId,
                'status' => self::STATUS_NORMAL,
            ])->count() > 0;
    }

    /**
     * 获取单条收藏记录
     *
     * @param int $uid 用户ID
     * @param string $module 模块标识
     * @param int $mid 模型ID
     * @param int $contentId 内容ID
     * @param bool $withDeleted 是否包含已取消的收藏
     * @return array
     */
    public function getFav(int $uid, string $module, int $mid, int $contentId, bool $withDeleted = false): array
    {
        if ($uid <= 0 || $contentId <= 0) {
            return [];
        }
        $query = UserFav::where([
            'uid' => $uid,
            'module' => trim($module),
            'mid' => $mid,
            'content_id' => $contentId,
        ]);
        if (!$withDeleted) {
            $query->where('status', self::STATUS_NORMAL);
        }
        return $query->findOrEmpty()->toArray();
    }

    /**
     * 用户收藏列表（按收藏时间倒序）
     *
     * @param int $uid 用户ID
     * @param string $module 模块标识，空字符串表示全部模块
     * @param int $page 页码
     * @param int $limit 每页条数
     * @return array{list:array, total:int, page:int, limit:int}
     */
    public function getList(int $uid, string $module = '', int $page = 1, int $limit = 20): array
    {
        $page = max(1, $page);
        $limit = max(1, min(100, $limit));

        $total = $this->listQuery($uid, $module)->count();
        $list = $total > 0
            ? $this->listQuery($uid, $module)
                ->order('create_time', 'desc')
                ->page($page, $limit)
                ->select()
                ->toArray()
            : [];

        return [
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
        ];
    }

    /**
     * 构建收藏列表查询（每次独立构建，避免复用同一 Query 实例导致条件污染）
     *
     * @param int $uid
     * @param string $module
     * @return \think\db\Query
     */
    protected function listQuery(int $uid, string $module = ''): \think\db\Query
    {
        $query = UserFav::where('uid', $uid)->where('status', self::STATUS_NORMAL);
        if ($module !== '') {
            $query->where('module', trim($module));
        }
        return $query;
    }

    /**
     * 用户收藏总数
     *
     * @param int $uid 用户ID
     * @param string $module 模块标识，空字符串表示全部模块
     * @return int
     */
    public function getCount(int $uid, string $module = ''): int
    {
        return $this->listQuery($uid, $module)->count();
    }
}
