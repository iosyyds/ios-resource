<?php
declare(strict_types=1);

namespace app;

use think\exception\Handle;
use think\exception\HttpException;
use think\exception\ValidateException;
use think\Response;
use Throwable;

/**
 * 全局异常处理：接口相关请求统一返回 JSON
 */
class ExceptionHandle extends Handle
{
    protected $ignoreReport = [
        HttpException::class,
        ValidateException::class,
    ];

    public function render($request, Throwable $e): Response
    {
        $path = ltrim((string) $request->pathinfo(), '/');
        $isApi = str_starts_with($path, 'api/') || $path === 'api' || $request->isJson() || $request->isAjax();

        if ($isApi) {
            if ($e instanceof ValidateException) {
                return json(['code' => 422, 'msg' => (string) $e->getError(), 'data' => null], 422);
            }

            if ($e instanceof HttpException) {
                $status = $e->getStatusCode();
                $msg    = $e->getMessage() ?: ($status === 404 ? '接口不存在' : '请求失败');
                return json(['code' => $status, 'msg' => $msg, 'data' => null], $status);
            }

            $msg = $this->app->isDebug() ? $e->getMessage() : '服务器内部错误，请稍后再试';
            return json(['code' => 500, 'msg' => $msg, 'data' => null], 500);
        }

        return parent::render($request, $e);
    }
}
