<?php
declare(strict_types=1);

namespace app\middleware;

use Closure;
use think\Request;
use think\Response;

/**
 * 跨域中间件：GitHub Pages 前台与宝塔后台不同源，需要 CORS
 */
class Cors
{
    public function handle(Request $request, Closure $next): Response
    {
        $headers = [
            'Access-Control-Allow-Origin'      => '*',
            'Access-Control-Allow-Methods'     => 'GET, POST, PUT, DELETE, OPTIONS',
            'Access-Control-Allow-Headers'     => 'Content-Type, Authorization, X-Requested-With, Accept',
            'Access-Control-Max-Age'           => '86400',
            'Access-Control-Expose-Headers'    => 'Content-Length, Content-Range',
        ];

        // 预检请求直接返回 204，无需进入路由
        if (strtoupper($request->method(true)) === 'OPTIONS') {
            return response('', 204)->header($headers);
        }

        $response = $next($request);
        $response->header($headers);

        return $response;
    }
}
