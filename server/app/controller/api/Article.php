<?php
declare(strict_types=1);

namespace app\controller\api;

use app\BaseController;
use app\model\Article as ArticleModel;
use app\model\Category as CategoryModel;
use think\facade\Db;
use think\response\Json;

/**
 * 公开接口：文章列表 / 详情
 */
class Article extends BaseController
{
    public function index(): Json
    {
        $page     = max(1, (int) $this->request->get('page', 1));
        $limit    = (int) $this->request->get('limit', 12);
        $limit    = $limit > 0 ? min($limit, 50) : 12;
        $category = (int) $this->request->get('category', 0);
        $keyword  = trim((string) $this->request->get('keyword', ''));
        $keyword  = mb_substr($keyword, 0, 50);

        $query = ArticleModel::where('status', ArticleModel::STATUS_PUBLISHED);

        if ($category > 0) {
            $query->where('category_id', $category);
        }
        if ($keyword !== '') {
            $like = '%' . $this->escapeLike($keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->whereLike('title', $like)
                    ->whereOr('summary', 'like', $like)
                    ->whereOr('tags', 'like', $like);
            });
        }

        $total = (int) (clone $query)->count();
        $rows  = $query
            ->field('id,title,summary,cover,category_id,tags,views,is_top,published_at,created_at,updated_at')
            ->order('is_top', 'desc')
            ->order('published_at', 'desc')
            ->order('id', 'desc')
            ->page($page, $limit)
            ->select()
            ->toArray();

        $categoryMap = CategoryModel::column('name', 'id');

        $list = [];
        foreach ($rows as $row) {
            $list[] = $this->formatItem($row, $categoryMap);
        }

        return $this->ok([
            'list'     => $list,
            'total'    => $total,
            'page'     => $page,
            'limit'    => $limit,
            'has_more' => $page * $limit < $total,
        ]);
    }

    public function read($id): Json
    {
        $id      = (int) $id;
        $article = ArticleModel::where('id', $id)
            ->where('status', ArticleModel::STATUS_PUBLISHED)
            ->find();

        if (!$article) {
            return $this->fail('文章不存在或尚未发布', 404, 404);
        }

        // 浏览量 +1（原子自增，避免并发覆盖）
        Db::name('articles')->where('id', $id)->inc('views')->update();

        $category = $article->category_id ? CategoryModel::find($article->category_id) : null;

        return $this->ok([
            'article' => [
                'id'            => (int) $article->id,
                'title'         => (string) $article->title,
                'summary'       => (string) $article->summary,
                'cover'         => (string) $article->cover,
                'category_id'   => (int) $article->category_id,
                'category_name' => $category ? (string) $category->name : '未分类',
                'tags'          => $this->splitTags((string) $article->tags),
                'content'       => (string) $article->content,
                'views'         => (int) $article->views + 1,
                'is_top'        => (int) $article->is_top,
                'published_at'  => $article->published_at ?: $article->created_at,
                'created_at'    => $article->created_at,
                'updated_at'    => $article->updated_at,
            ],
        ]);
    }

    private function formatItem(array $row, array $categoryMap): array
    {
        $categoryId = (int) ($row['category_id'] ?? 0);
        return [
            'id'            => (int) $row['id'],
            'title'         => (string) $row['title'],
            'summary'       => (string) $row['summary'],
            'cover'         => (string) ($row['cover'] ?? ''),
            'category_id'   => $categoryId,
            'category_name' => (string) ($categoryMap[$categoryId] ?? '未分类'),
            'tags'          => $this->splitTags((string) ($row['tags'] ?? '')),
            'views'         => (int) ($row['views'] ?? 0),
            'is_top'        => (int) ($row['is_top'] ?? 0),
            'published_at'  => $row['published_at'] ?: $row['created_at'],
            'created_at'    => $row['created_at'],
            'updated_at'    => $row['updated_at'],
        ];
    }

    private function splitTags(string $tags): array
    {
        if ($tags === '') {
            return [];
        }
        $list = array_filter(array_map('trim', explode(',', $tags)));
        return array_values($list);
    }

    private function escapeLike(string $keyword): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
    }
}
