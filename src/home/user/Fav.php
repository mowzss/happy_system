<?php
declare (strict_types=1);

namespace app\home\user;

use app\common\controllers\BaseUser;
use app\logic\user\FavLogic;
use think\facade\Db;

/**
 * 会员收藏夹
 *
 * 后端 FavLogic 已完整（toggle/add/cancel/isFav/getFav/getList/getCount），
 * 本控制器只做分页读取与展示，收藏动作由内容详情页调用 ContentHome::fav() 完成。
 */
class Fav extends BaseUser
{
    /**
     * 我的收藏
     * @return string
     */
    public function index(): string
    {
        $uid = (int)$this->user['id'];
        $module = trim((string)$this->request->param('module', ''));
        $page = max(1, (int)$this->request->param('page', 1));
        $limit = 20;

        $result = FavLogic::instance()->getList($uid, $module, $page, $limit);

        // 频道标签（仅列出用户实际收藏过的模块）
        $modules = Db::name('user_fav')
            ->where('uid', $uid)
            ->where('status', FavLogic::STATUS_NORMAL)
            ->group('module')
            ->column('module');
        $moduleTitles = Db::name('system_module')->whereIn('dir', $modules)->column('title', 'dir');

        $this->assign([
            'list' => $result['list'],
            'total' => $result['total'],
            'page' => $result['page'],
            'limit' => $result['limit'],
            'pages' => $this->buildPages($result['total'], $result['page'], $limit, $module),
            'module' => $module,
            'module_titles' => $moduleTitles,
        ]);
        return $this->fetch();
    }

    /**
     * 简单分页 HTML
     * @param int $total
     * @param int $page
     * @param int $limit
     * @param string $module
     * @return string
     */
    private function buildPages(int $total, int $page, int $limit, string $module): string
    {
        $pages = (int)ceil($total / max(1, $limit));
        if ($pages <= 1) {
            return '';
        }
        $html = '<div class="uc-pager">';
        for ($i = 1; $i <= $pages; $i++) {
            $param = ['page' => $i];
            if ($module !== '') {
                $param['module'] = $module;
            }
            $url = (string)urls('user/fav/index', $param);
            $class = $i === $page ? ' active' : '';
            $html .= '<a class="uc-page' . $class . '" href="' . htmlspecialchars($url, ENT_QUOTES) . '">' . $i . '</a>';
        }
        $html .= '</div>';
        return $html;
    }
}
