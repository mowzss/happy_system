<?php
declare(strict_types=1);

namespace app\home\user;

use app\common\controllers\BaseUser;
use think\facade\Db;

/**
 * 网站认证 / 认领（sites 频道）
 *
 * 采用文件认证：系统生成随机校验串与验证文件名，用户把纯文本文件放到目标站根目录，
 * 服务端 HTTP 抓取该文件并比对内容，通过后标记已认证；认领成功后网站归属改为认证人。
 *
 * 状态：cert_status 0未认证 1认证中 2已认证；认证中的网站仅申请人可继续或取消。
 */
class Certify extends BaseUser
{
    /**
     * 我的网站 / 认证管理
     * @return string
     */
    public function index(): string
    {
        $uid = (int)($this->user['id'] ?? 0);
        $mainTable = Db::name('sites_content')->getTable();

        // 遍历所有模型分表（认证字段按分表存储），按 cert_uid / uid 归属取回本人记录
        $rows = [];
        $mids = Db::name('sites_content')->distinct(true)->column('mid');
        foreach ($mids as $mid) {
            $mid = (int)$mid;
            if ($mid <= 0) {
                continue;
            }
            $extTable = Db::name('sites_content_' . $mid)->getTable();
            $items = Db::name('sites_content_' . $mid)
                ->alias('e')
                ->join($mainTable . ' c', 'c.id = e.id')
                ->where(function ($query) use ($uid) {
                    $query->where('c.uid', $uid)
                        ->whereOr(function ($q) use ($uid) {
                            $q->where('e.cert_uid', $uid)->where('e.cert_status', 1);
                        });
                })
                ->field('c.id,c.title,c.uid,c.status AS content_status,c.create_time,'
                    . 'e.host,e.site_url,e.site_status,e.cert_status,e.cert_type,e.cert_uid,e.cert_apply_time,e.cert_time,e.cert_file')
                ->select()
                ->toArray();
            foreach ($items as $item) {
                $item['mid'] = $mid;
                $rows[] = $item;
            }
        }
        usort($rows, static fn($a, $b) => (int)($b['cert_apply_time'] ?? 0) <=> (int)($a['cert_apply_time'] ?? 0)
            ?: (int)($b['create_time'] ?? 0) <=> (int)($a['create_time'] ?? 0));
        $rows = array_slice($rows, 0, 200);

        foreach ($rows as &$row) {
            $row['is_owner'] = (int)($row['uid'] ?? 0) === $uid;
            $row['cert_status'] = (int)($row['cert_status'] ?? 0);
            $row['cert_status_text'] = match ($row['cert_status']) {
                1 => '认证中',
                2 => '已认证',
                default => '未认证',
            };
            $row['content_status_text'] = match ((int)($row['content_status'] ?? 0)) {
                0 => '审核中',
                1 => '已通过',
                2 => '已推荐',
                default => '未知',
            };
        }
        unset($row);

        $this->assign([
            'list' => $rows,
            'uid' => $uid,
        ]);
        return $this->fetch();
    }

    /**
     * 发起认证 / 认领：生成校验串与验证文件，随后进入验证引导页
     * @param int $id
     * @return void
     */
    public function apply(int $id = 0): void
    {
        $id = $id ?: (int)$this->request->param('id', 0);
        if ($id <= 0) {
            $this->error('参数错误');
        }
        $uid = (int)($this->user['id'] ?? 0);
        $mid = (int)Db::name('sites_content')->where('id', $id)->value('mid');
        if ($mid <= 0) {
            $this->error('网站不存在');
        }
        $ext = Db::name('sites_content_' . $mid)->where('id', $id)->find();
        if (empty($ext)) {
            $this->error('网站不存在');
        }
        $status = (int)($ext['cert_status'] ?? 0);
        if ($status === 2) {
            $this->error('该网站已认证，无需重复认证');
        }
        if ($status === 1 && (int)($ext['cert_uid'] ?? 0) !== $uid) {
            $this->error('该网站正在被其他用户认领中，请稍后再试');
        }
        if ((int)($ext['site_status'] ?? 1) !== 1) {
            $this->error('该网站信息已失效，暂不能认证');
        }
        if (!$this->safeHost((string)($ext['host'] ?? ''))) {
            $this->error('网站域名不合法，无法进行文件认证');
        }

        if ($status !== 1) {
            $token = bin2hex(random_bytes(16));
            Db::name('sites_content_' . $mid)->where('id', $id)->update([
                'cert_status' => 1,
                'cert_type' => 'file',
                'cert_token' => $token,
                'cert_file' => 'yx-verify-' . $token . '.txt',
                'cert_uid' => $uid,
                'cert_apply_time' => time(),
                'cert_time' => 0,
            ]);
        }
        $this->redirect((string)urls('user/certify/verify', ['id' => $id]));
    }

    /**
     * 验证引导页 + 执行校验
     * @param int $id
     * @return string|void
     */
    public function verify(int $id = 0)
    {
        $id = $id ?: (int)$this->request->param('id', 0);
        if ($id <= 0) {
            $this->error('参数错误');
        }
        $uid = (int)($this->user['id'] ?? 0);
        $mid = (int)Db::name('sites_content')->where('id', $id)->value('mid');
        if ($mid <= 0) {
            $this->error('网站不存在');
        }
        $mainTable = Db::name('sites_content')->getTable();
        $ext = Db::name('sites_content_' . $mid)
            ->alias('e')
            ->join($mainTable . ' c', 'c.id = e.id')
            ->where('e.id', $id)
            ->field('c.title,e.host,e.scheme,e.site_url,e.cert_status,e.cert_token,e.cert_file,e.cert_uid')
            ->find();
        if (empty($ext)) {
            $this->error('网站不存在');
        }
        if ((int)($ext['cert_uid'] ?? 0) !== $uid) {
            $this->error('无权操作该认证');
        }
        if ((int)($ext['cert_status'] ?? 0) !== 1) {
            $this->error('该网站未处于认证中状态');
        }

        $scheme = (string)($ext['scheme'] ?: 'http');
        $scheme = in_array($scheme, ['http', 'https'], true) ? $scheme : 'http';
        $host = (string)($ext['host'] ?? '');
        $file = (string)($ext['cert_file'] ?? '');
        $verifyUrl = $scheme . '://' . $host . '/' . $file;

        if ($this->request->isPost()) {
            [$ok, $result] = $this->fetchVerifyFile($verifyUrl);
            if (!$ok) {
                $this->error($result);
            }
            if (trim($result) !== (string)($ext['cert_token'] ?? '')) {
                $this->error('验证文件内容不匹配，请确认已将文件放到网站根目录且内容一致');
            }
            Db::name('sites_content_' . $mid)->where('id', $id)->update([
                'cert_status' => 2,
                'cert_time' => time(),
                'uid' => $uid,
            ]);
            // 认领成功后归属改为认证人（主表同步）
            Db::name('sites_content')->where('id', $id)->update(['uid' => $uid]);
            $this->success('认证成功，您已成为该网站的所有者', '', (string)urls('user/certify/index'));
        }

        $this->assign('info', [
            'id' => $id,
            'title' => (string)($ext['title'] ?? ''),
            'host' => $host,
            'file' => $file,
            'token' => (string)($ext['cert_token'] ?? ''),
            'verify_url' => $verifyUrl,
            'download_url' => (string)urls('user/certify/file', ['id' => $id]),
        ]);
        return $this->fetch();
    }

    /**
     * 下载验证文件（纯文本）
     * @param int $id
     * @return \think\Response
     */
    public function file(int $id = 0): \think\Response
    {
        $id = $id ?: (int)$this->request->param('id', 0);
        $uid = (int)($this->user['id'] ?? 0);
        $mid = $id > 0 ? (int)Db::name('sites_content')->where('id', $id)->value('mid') : 0;
        $ext = $mid > 0 ? Db::name('sites_content_' . $mid)->where('id', $id)->find() : null;
        if (empty($ext) || (int)($ext['cert_uid'] ?? 0) !== $uid || (int)($ext['cert_status'] ?? 0) !== 1) {
            abort(404, '验证文件不存在');
        }
        $content = (string)($ext['cert_token'] ?? '');
        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . (string)($ext['cert_file'] ?? 'verify.txt') . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ], 'html');
    }

    /**
     * 取消认证
     * @param int $id
     * @return void
     */
    public function cancel(int $id = 0): void
    {
        $id = $id ?: (int)$this->request->param('id', 0);
        if ($id <= 0) {
            $this->error('参数错误');
        }
        $uid = (int)($this->user['id'] ?? 0);
        $mid = (int)Db::name('sites_content')->where('id', $id)->value('mid');
        if ($mid <= 0) {
            $this->error('认证记录不存在或无权操作');
        }
        $ext = Db::name('sites_content_' . $mid)->where('id', $id)->find();
        if (empty($ext) || (int)($ext['cert_uid'] ?? 0) !== $uid || (int)($ext['cert_status'] ?? 0) !== 1) {
            $this->error('认证记录不存在或无权操作');
        }
        Db::name('sites_content_' . $mid)->where('id', $id)->update([
            'cert_status' => 0,
            'cert_type' => '',
            'cert_token' => '',
            'cert_file' => '',
            'cert_uid' => 0,
            'cert_apply_time' => 0,
            'cert_time' => 0,
        ]);
        $this->success('已取消认证');
    }


    /**
     * 校验域名合法性：仅允许域名，禁止 IP / localhost，降低 SSRF 风险
     * @param string $host
     * @return bool
     */
    private function safeHost(string $host): bool
    {
        $host = strtolower(trim($host));
        if ($host === '' || !preg_match('/^[a-z0-9][a-z0-9.\-]*\.[a-z]{2,}$/', $host)) {
            return false;
        }
        return filter_var($host, FILTER_VALIDATE_IP) === false;
    }

    /**
     * 抓取验证文件
     * @param string $url
     * @return array{0: bool, 1: string} [是否成功, 内容或错误说明]
     */
    private function fetchVerifyFile(string $url): array
    {
        if (!function_exists('curl_init')) {
            return [false, '服务器缺少 curl 扩展，无法完成认证'];
        }
        if (!preg_match('#^https?://[a-z0-9.\-]+(?::\d+)?/#i', $url)) {
            return [false, '验证地址不合法'];
        }
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; SiteVerify/1.0)',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $errno ? (string)curl_error($ch) : '';
        $finalUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        if ($errno) {
            return [false, '无法访问验证文件：' . $error];
        }
        if ($httpCode !== 200) {
            return [false, '验证文件返回 HTTP ' . $httpCode . '，请确认文件已放到网站根目录'];
        }
        if (!preg_match('#^https?://#i', $finalUrl)) {
            return [false, '验证地址跳转异常'];
        }
        return [true, (string)$body];
    }
}
