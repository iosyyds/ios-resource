<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 文章模型
 *
 * @property int    $id
 * @property string $title
 * @property string $summary
 * @property string $cover
 * @property int    $category_id
 * @property string $tags
 * @property string $content
 * @property int    $status
 * @property int    $is_top
 * @property int    $views
 * @property string $published_at
 * @property string $created_at
 * @property string $updated_at
 */
class Article extends Model
{
    protected $name = 'articles';

    // 时间字段由业务代码显式写入，避免不同 ORM 版本自动时间戳格式差异
    protected $autoWriteTimestamp = false;

    /** 状态：草稿 */
    public const STATUS_DRAFT = 0;
    /** 状态：已发布 */
    public const STATUS_PUBLISHED = 1;
}
