<?php
declare(strict_types=1);

namespace app\controller\api\admin;

use app\BaseController;
use app\model\Article as ArticleModel;
use app\model\Category as CategoryModel;
use think\response\Json;

/**
 * 后台：文章管理（增删改查）
 */
class Article extends BaseController
{
    public function index(): Json
    {
        $page     = max(1, (int) $this->request->get('page', 1));
        $limit    = (int) $this->request->get('limit', 10);
        $limit    = $limit > 0 ? min($limit, 50) : 10;
        $keyword  = trim((string) $this->request->get('keyword', ''));
        $status   = $this->request->get('status', '');
        $category = (int) $this->request->get('category', 0);

        $query = ArticleModel::field('id,title,summary,cover,category_id,tags,status,is_top,views,published_at,created_at,updated_at');

        if ($keyword !== '') {
            $query->whereLike('title', '%' . $keyword . '%');
        }
        if ($status !== '' && $status !== null && in_array((string) $status, ['0', '1'], true)) {
            $query->where('status', (int) $status);
        }
        if ($category > 0) {
            $query->where('category_id', $category);
        }

        $total = (int) (clone $query)->count();
        $rows  = $query->order('is_top', 'desc')
            ->order('id', 'desc')
            ->page($page, $limit)
            ->select()
            ->toArray();

        $categoryMap = CategoryModel::column('name', 'id');

        $list = [];
        foreach ($rows as $row) {
            $categoryId = (int) $row['category_id'];
            $list[] = [
                'id'            => (int) $row['id'],
                'title'         => (string) $row['title'],
                'summary'       => (string) $row['summary'],
                'cover'         => (string) $row['cover'],
                'category_id'   => $categoryId,
                'category_name' => (string) ($categoryMap[$categoryId] ?? '未分类'),
                'tags'          => $row['tags'] === '' ? [] : array_values(array_filter(array_map('trim', explode(',', (string) $row['tags'])))),
                'status'        => (int) $row['status'],
                'is_top'        => (int) $row['is_top'],
                'views'         => (int) $row['views'],
                'published_at'  => $row['published_at'],
                'created_at'    => $row['created_at'],
                'updated_at'    => $row['updated_at'],
            ];
        }

        return $this->ok([
            'list'  => $list,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
        ]);
    }

    public function read($id): Json
    {
        $article = ArticleModel::find((int) $id);
        if (!$article) {
            return $this->fail('文章不存在', 404, 404);
        }

        return $this->ok([
            'article' => [
                'id'           => (int) $article->id,
                'title'        => (string) $article->title,
                'summary'      => (string) $article->summary,
                'cover'        => (string) $article->cover,
                'category_id'  => (int) $article->category_id,
                'tags'         => (string) $article->tags,
                'content'      => (string) $article->content,
                'status'       => (int) $article->status,
                'is_top'       => (int) $article->is_top,
                'views'        => (int) $article->views,
                'published_at' => $article->published_at,
                'created_at'   => $article->created_at,
                'updated_at'   => $article->updated_at,
            ],
        ]);
    }

    /**
     * 新增或更新文章：POST /api/admin/articles 或 /api/admin/articles/:id
     */
    public function save($id = 0): Json
    {
        $id   = (int) $id;
        $data = $this->payload();

        $title   = trim((string) ($data['title'] ?? ''));
        $content = (string) ($data['content'] ?? '');

        if ($title === '') {
            return $this->fail('请填写文章标题');
        }
        if (mb_strlen($title) > 150) {
            return $this->fail('标题不能超过 150 个字');
        }
        if (trim(strip_tags($content)) === '') {
            return $this->fail('请填写文章内容');
        }

        $status = (int) ($data['status'] ?? 0) === 1 ? 1 : 0;

        $categoryId = (int) ($data['category_id'] ?? 0);
        if ($categoryId > 0 && !CategoryModel::find($categoryId)) {
            $categoryId = 0;
        }

        $isTop = (int) ($data['is_top'] ?? 0) === 1 ? 1 : 0;

        $tags = $this->normalizeTags((string) ($data['tags'] ?? ''));

        $summary = trim((string) ($data['summary'] ?? ''));
        if ($summary === '') {
            $summary = $this->makeSummary($content, 110);
        }
        $summary = mb_substr($summary, 0, 300);

        $cover = trim((string) ($data['cover'] ?? ''));
        $cover = mb_substr($cover, 0, 255);

        $publishedAt = trim((string) ($data['published_at'] ?? ''));
        if ($publishedAt !== '') {
            $ts = strtotime($publishedAt);
            $publishedAt = $ts ? date('Y-m-d H:i:s', $ts) : null;
        } else {
            $publishedAt = null;
        }

        $now = date('Y-m-d H:i:s');

        if ($id > 0) {
            $article = ArticleModel::find($id);
            if (!$article) {
                return $this->fail('文章不存在', 404, 404);
            }

            if ($status === ArticleModel::STATUS_PUBLISHED && !$publishedAt) {
                $publishedAt = $article->published_at ?: $now;
            }

            $article->title        = $title;
            $article->summary      = $summary;
            $article->cover        = $cover;
            $article->category_id  = $categoryId;
            $article->tags         = $tags;
            $article->content      = $content;
            $article->status       = $status;
            $article->is_top       = $isTop;
            $article->published_at = $publishedAt;
            $article->updated_at   = $now;
            $article->save();

            return $this->ok(['id' => $id], '保存成功');
        }

        if ($status === ArticleModel::STATUS_PUBLISHED && !$publishedAt) {
            $publishedAt = $now;
        }

        $article = new ArticleModel();
        $article->title        = $title;
        $article->summary      = $summary;
        $article->cover        = $cover;
        $article->category_id  = $categoryId;
        $article->tags         = $tags;
        $article->content      = $content;
        $article->status       = $status;
        $article->is_top       = $isTop;
        $article->views        = 0;
        $article->published_at = $publishedAt;
        $article->created_at   = $now;
        $article->updated_at   = $now;
        $article->save();

        return $this->ok(['id' => (int) $article->id], $status === 1 ? '发布成功' : '草稿已保存');
    }

    public function delete($id): Json
    {
        $article = ArticleModel::find((int) $id);
        if (!$article) {
            return $this->fail('文章不存在', 404, 404);
        }
        $article->delete();

        return $this->ok(null, '文章已删除');
    }

    private function normalizeTags(string $tags): string
    {
        $tags = str_replace('，', ',', $tags);
        $list = array_filter(array_map('trim', explode(',', $tags)), static fn ($t) => $t !== '');
        $list = array_map(static fn ($t) => mb_substr($t, 0, 20), $list);
        $list = array_unique($list);

        return implode(',', array_slice($list, 0, 6));
    }

    private function makeSummary(string $content, int $length): string
    {
        $text = strip_tags($content);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        $text = trim($text);

        return mb_substr($text, 0, $length);
    }
}
