<?php
declare(strict_types=1);

namespace app\controller\api;

use app\BaseController;
use app\service\Setting;
use think\response\Json;

/**
 * 公开接口：站点信息
 */
class Site extends BaseController
{
    public function info(): Json
    {
        return $this->ok([
            'site' => Setting::all(),
        ]);
    }
}
