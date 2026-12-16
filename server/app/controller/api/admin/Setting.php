<?php
declare(strict_types=1);

namespace app\controller\api\admin;

use app\BaseController;
use app\service\Setting as SettingService;
use think\response\Json;

/**
 * 后台：站点设置
 */
class Setting extends BaseController
{
    public function index(): Json
    {
        return $this->ok([
            'settings' => SettingService::all(),
        ]);
    }

    public function save(): Json
    {
        $data = $this->payload();

        // 仅允许保存白名单字段
        $allowed = [];
        foreach (SettingService::DEFAULTS as $name => $default) {
            if (array_key_exists($name, $data)) {
                $value = trim((string) $data[$name]);
                if ($name === 'github_url' && $value !== '' && !preg_match('#^https?://#i', $value)) {
                    return $this->fail('GitHub 链接需要以 http:// 或 https:// 开头');
                }
                $allowed[$name] = mb_substr($value, 0, 500);
            }
        }

        if (empty($allowed)) {
            return $this->fail('没有需要保存的设置');
        }

        SettingService::save($allowed);

        return $this->ok([
            'settings' => SettingService::all(),
        ], '设置已保存');
    }
}
