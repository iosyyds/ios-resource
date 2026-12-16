<?php
declare(strict_types=1);

namespace app;

use think\App;
use think\Request;
use think\response\Json;

/**
 * 控制器基类：统一 JSON 响应格式
 * 成功：{"code":0,"msg":"ok","data":...}
 * 失败：{"code":1,"msg":"错误说明","data":null}
 */
abstract class BaseController
{
    protected App $app;
    protected Request $request;

    public function __construct(App $app)
    {
        $this->app     = $app;
        $this->request = $this->app->request;
        $this->initialize();
    }

    protected function initialize(): void
    {
    }

    protected function ok($data = null, string $msg = 'ok'): Json
    {
        return json([
            'code' => 0,
            'msg'  => $msg,
            'data' => $data,
        ]);
    }

    protected function fail(string $msg = '请求失败', int $code = 1, int $httpStatus = 200, $data = null): Json
    {
        return json([
            'code' => $code,
            'msg'  => $msg,
            'data' => $data,
        ], $httpStatus);
    }

    /**
     * 读取请求参数：同时兼容表单、JSON Body、URL 参数
     */
    protected function payload(): array
    {
        $data = $this->request->post();
        if (empty($data)) {
            $raw = (string) $this->request->getInput();
            if ($raw !== '') {
                $json = json_decode($raw, true);
                if (is_array($json)) {
                    $data = $json;
                }
            }
        }

        if (empty($data)) {
            $data = $this->request->get();
        }

        return is_array($data) ? $data : [];
    }

    /**
     * 当前登录管理员（由 AdminAuth 中间件写入）
     */
    protected function admin(): ?array
    {
        $admin = $this->request->middleware('admin');
        return is_array($admin) ? $admin : null;
    }
}
