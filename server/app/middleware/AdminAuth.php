<?php
declare(strict_types=1);

namespace app\middleware;

use app\model\Admin;
use app\service\Token;
use Closure;
use think\Request;
use think\Response;

/**
 * 后台接口鉴权：Authorization: Bearer <token>
 */
class AdminAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->header('authorization', '');
        $token  = '';

        if (stripos($header, 'Bearer ') === 0) {
            $token = trim(substr($header, 7));
        }
        if ($token === '') {
            $token = (string) $request->param('token', '');
        }

        $payload = $token !== '' ? Token::parse($token) : null;
        if ($payload === null) {
            return json(['code' => 401, 'msg' => '登录已失效，请重新登录', 'data' => null], 401);
        }

        $admin = Admin::find($payload['uid']);
        if (!$admin) {
            return json(['code' => 401, 'msg' => '账号不存在或已被禁用', 'data' => null], 401);
        }

        $request->withMiddleware([
            'admin' => [
                'id'       => (int) $admin->id,
                'username' => (string) $admin->username,
                'nickname' => (string) $admin->nickname,
            ],
        ]);

        return $next($request);
    }
}
