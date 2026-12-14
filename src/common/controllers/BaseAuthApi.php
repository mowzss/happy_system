<?php
declare (strict_types=1);


namespace app\common\controllers;

use happy\admin\libs\Controller;
use happy\admin\libs\jwt\Jwt;
use think\App;

/**
 * 需鉴权的 API 基类。
 *
 * 鉴权约定（新的分层模型）：
 * - 继承本类 = 需要登录鉴权；继承 BaseApi = 公开接口，无需鉴权。
 * - 鉴权在本基类完成，不依赖全局 JWT 中间件，因此不存在白名单膨胀问题。
 * - 校验链：取 token → verify（含签名/有效期/场景/黑名单/单点登录）→ 取 uid。
 *   不可只解码不验签：仅解码可被伪造，故统一走 Jwt::verify()。
 */
class BaseAuthApi extends Controller
{
    protected int $uid;

    protected Jwt $jwt;

    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->jwt = new Jwt();
    }

    protected function initialize(): void
    {
        $this->app->event->trigger('AuthApiControllerInit');

        try {
            $token = Jwt::tokenFromRequest($this->request);
            if (!$token) {
                $this->json([], 401, '未授权');
            }
            // 完整校验：签名、有效期、场景、黑名单、单点登录
            $claims = $this->jwt->verify($token, 'default');
            $this->uid = (int)($claims['id'] ?? $claims['uid'] ?? 0);
            if (!$this->uid) {
                $this->json([], 401, '未授权');
            }
        } catch (\Throwable $e) {
            $this->json([], 401, '未授权');
        }

        parent::initialize();
    }
}
