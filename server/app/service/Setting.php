<?php
declare(strict_types=1);

namespace app\service;

use think\facade\Db;

/**
 * 站点设置：读取 settings 表并与默认值合并
 */
class Setting
{
    public const DEFAULTS = [
        'site_name'    => 'iOS 资源站',
        'site_desc'    => 'iOS 实用教程、签名工具、IPA 资源与玩机技巧分享',
        'site_keywords' => 'iOS,iPhone,IPA,苹果签名,快捷指令,玩机技巧',
        'announcement' => '',
        'icp'          => '',
        'footer_text'  => '© iOS 资源站 · 用心分享每一个 iOS 技巧',
        'github_url'   => 'https://github.com/iosyyds',
        'contact'      => '',
    ];

    /**
     * @return array<string,string>
     */
    public static function all(): array
    {
        $rows = [];
        try {
            $rows = Db::name('settings')->column('value', 'name');
        } catch (\Throwable $e) {
            // 安装前数据表不存在时返回默认值
        }

        $settings = self::DEFAULTS;
        foreach ($rows as $name => $value) {
            if (array_key_exists($name, self::DEFAULTS) && $value !== null) {
                $settings[$name] = (string) $value;
            }
        }
        return $settings;
    }

    public static function save(array $data): void
    {
        $now = date('Y-m-d H:i:s');
        foreach (self::DEFAULTS as $name => $default) {
            if (!array_key_exists($name, $data)) {
                continue;
            }
            $value = trim((string) $data[$name]);
            $exists = Db::name('settings')->where('name', $name)->find();
            if ($exists) {
                Db::name('settings')->where('name', $name)->update(['value' => $value]);
            } else {
                Db::name('settings')->insert([
                    'name'       => $name,
                    'value'      => $value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
