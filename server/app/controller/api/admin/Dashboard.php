<?php
declare(strict_types=1);

namespace app\controller\api\admin;

use app\BaseController;
use app\model\Article;
use app\model\Category;
use think\facade\Db;
use think\response\Json;

/**
 * 后台：仪表盘统计
 */
class Dashboard extends BaseController
{
    public function stats(): Json
    {
        $published = (int) Article::where('status', Article::STATUS_PUBLISHED)->count();
        $draft     = (int) Article::where('status', Article::STATUS_DRAFT)->count();
        $category  = (int) Category::count();
        $views     = (int) Db::name('articles')->sum('views');

        $latest = Article::field('id,title,status,views,updated_at,published_at')
            ->order('updated_at', 'desc')
            ->order('id', 'desc')
            ->limit(6)
            ->select()
            ->toArray();

        $latestList = array_map(static function (array $row): array {
            return [
                'id'           => (int) $row['id'],
                'title'        => (string) $row['title'],
                'status'       => (int) $row['status'],
                'views'        => (int) $row['views'],
                'updated_at'   => $row['updated_at'],
                'published_at' => $row['published_at'],
            ];
        }, $latest);

        return $this->ok([
            'published' => $published,
            'draft'     => $draft,
            'categories' => $category,
            'views'     => $views,
            'latest'    => $latestList,
        ]);
    }
}
