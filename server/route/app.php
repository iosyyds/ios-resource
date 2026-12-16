<?php
// +----------------------------------------------------------------------
// | 路由定义
// +----------------------------------------------------------------------

use think\facade\Route;

// 健康检查 / 服务信息
Route::get('/', function () {
    return json([
        'code' => 0,
        'msg'  => 'iOS Resource API is running',
        'data' => [
            'service' => 'ios-resource-api',
            'time'    => date('Y-m-d H:i:s'),
        ],
    ]);
});

Route::group('api', function () {
    // ==================== 公开接口 ====================
    Route::get('site', 'api.Site/info');
    Route::get('categories', 'api.Category/index');
    Route::get('articles', 'api.Article/index');
    Route::get('articles/:id', 'api.Article/read')->pattern(['id' => '\d+']);

    // ==================== 后台登录（无需鉴权）====================
    Route::post('admin/login', 'api.admin.Auth/login');

    // ==================== 后台接口（需要 Token）====================
    Route::group('admin', function () {
        Route::get('me', 'api.admin.Auth/me');
        Route::post('password', 'api.admin.Auth/password');

        Route::get('dashboard', 'api.admin.Dashboard/stats');

        Route::get('articles', 'api.admin.Article/index');
        Route::post('articles', 'api.admin.Article/save');
        Route::get('articles/:id', 'api.admin.Article/read')->pattern(['id' => '\d+']);
        Route::post('articles/:id', 'api.admin.Article/save')->pattern(['id' => '\d+']);
        Route::delete('articles/:id', 'api.admin.Article/delete')->pattern(['id' => '\d+']);

        Route::get('categories', 'api.admin.Category/index');
        Route::post('categories', 'api.admin.Category/save');
        Route::post('categories/:id', 'api.admin.Category/save')->pattern(['id' => '\d+']);
        Route::delete('categories/:id', 'api.admin.Category/delete')->pattern(['id' => '\d+']);

        Route::get('settings', 'api.admin.Setting/index');
        Route::post('settings', 'api.admin.Setting/save');

        Route::post('upload', 'api.admin.Upload/upload');
    })->middleware('admin_auth');
});

// 未匹配路由返回 JSON 404（由 ExceptionHandle 统一渲染）
Route::fallback(function () {
    return json(['code' => 404, 'msg' => '接口不存在', 'data' => null], 404);
});
