/* =========================================================
   首页逻辑：站点信息、分类筛选、搜索、文章列表与加载更多
   ========================================================= */
(function () {
  'use strict';

  var PAGE_SIZE = (window.SITE_CONFIG && window.SITE_CONFIG.pageSize) || 9;
  var state = { page: 1, category: 0, keyword: '', hasMore: false, loading: false, total: 0 };

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function fmtDate(s) {
    if (!s) return '';
    var m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? m[1] + '-' + m[2] + '-' + m[3] : String(s).slice(0, 10);
  }
  function fmtViews(n) {
    n = Number(n) || 0;
    return n >= 10000 ? (n / 10000).toFixed(1) + 'w' : (n >= 1000 ? (n / 1000).toFixed(1) + 'k' : String(n));
  }
  function applySite(site) {
    site = site || {};
    document.querySelectorAll('[data-site-name]').forEach(function (el) { el.textContent = site.site_name || 'iOS 资源站'; });
    document.querySelectorAll('[data-site-desc]').forEach(function (el) { el.textContent = site.site_desc || ''; });
    document.querySelectorAll('[data-footer]').forEach(function (el) { el.textContent = site.footer_text || ''; });
    document.querySelectorAll('[data-github]').forEach(function (el) { if (site.github_url) el.href = site.github_url; });
    document.querySelectorAll('[data-icp]').forEach(function (el) {
      if (site.icp) { el.textContent = site.icp; el.classList.remove('hidden'); }
    });
    document.querySelectorAll('[data-contact]').forEach(function (el) {
      if (site.contact) {
        el.textContent = site.contact;
        el.href = /^https?:\/\//i.test(site.contact) ? site.contact : '#contact';
        el.classList.remove('hidden');
      }
    });
    document.title = (site.site_name || 'iOS 资源站') + (site.site_desc ? ' · ' + site.site_desc : '');
    var desc = document.querySelector('meta[name="description"]');
    if (desc && site.site_desc) desc.setAttribute('content', site.site_desc);
    var kw = document.querySelector('meta[name="keywords"]');
    if (site.site_keywords) {
      if (!kw) { kw = document.createElement('meta'); kw.setAttribute('name', 'keywords'); document.head.appendChild(kw); }
      kw.setAttribute('content', site.site_keywords);
    }
    if (site.announcement) {
      $('noticeText').textContent = site.announcement;
      $('noticeBar').classList.remove('hidden');
      $('noticeClose').onclick = function () { $('noticeBar').classList.add('hidden'); };
    }
  }

  function renderCategories(categories) {
    var bar = $('categoryBar');
    var total = 0;
    categories.forEach(function (c) { total += Number(c.article_count) || 0; });
    var html = '<button class="category-pill' + (state.category === 0 ? ' active' : '') + '" data-cat="0">全部<span class="count">' + total + '</span></button>';
    categories.forEach(function (c) {
      html += '<button class="category-pill' + (Number(state.category) === Number(c.id) ? ' active' : '') + '" data-cat="' + c.id + '">' + esc(c.name) +
        (Number(c.article_count) > 0 ? '<span class="count">' + c.article_count + '</span>' : '') + '</button>';
    });
    bar.innerHTML = html;
    bar.querySelectorAll('.category-pill').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var cat = Number(btn.dataset.cat);
        if (cat === state.category) return;
        state.category = cat;
        bar.querySelectorAll('.category-pill').forEach(function (b) { b.classList.toggle('active', b === btn); });
        loadArticles(true);
        scrollToArticles();
      });
    });
  }

  function cardHtml(a, index) {
    var cover = a.cover ? API.assetUrl(a.cover) : '';
    var tags = (a.tags || []).slice(0, 2).map(function (t) { return '<span class="tag">' + esc(t) + '</span>'; }).join('');
    var placeholder = '<div class="placeholder">' + esc((a.category_name || 'iOS').slice(0, 6)) + '<small>' + esc(fmtDate(a.published_at)) + '</small></div>';
    return '<article class="article-card" style="animation-delay:' + Math.min(index * 45, 360) + 'ms">' +
      '<a href="./article.html?id=' + encodeURIComponent(a.id) + '" aria-label="' + esc(a.title) + '">' +
        '<div class="card-cover">' +
          (Number(a.is_top) === 1 ? '<span class="pin">置顶</span>' : '') +
          placeholder +
          (cover ? '<img src="' + esc(cover) + '" alt="' + esc(a.title) + '" loading="lazy" onerror="this.remove()">' : '') +
        '</div>' +
      '</a>' +
      '<div class="card-body">' +
        '<a href="./article.html?id=' + encodeURIComponent(a.id) + '"><h3 class="card-title">' + esc(a.title) + '</h3></a>' +
        '<p class="card-summary">' + esc(a.summary || '') + '</p>' +
        '<div class="card-foot">' +
          '<div class="tags">' + tags + '</div>' +
          '<span class="views"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>' + fmtViews(a.views) + '</span>' +
        '</div>' +
      '</div>' +
    '</article>';
  }

  function skeletonHtml(count) {
    var html = '';
    for (var i = 0; i < count; i++) {
      html += '<div class="skeleton"><div class="sk-cover"></div><div class="sk-body"><div class="sk-line w45"></div><div class="sk-line"></div><div class="sk-line w80"></div><div class="sk-line w60"></div></div></div>';
    }
    return html;
  }

  function updateMeta() {
    var parts = [];
    if (state.keyword) parts.push('搜索「' + state.keyword + '」');
    parts.push('共 ' + state.total + ' 篇文章');
    $('resultMeta').textContent = parts.join(' · ');
    $('sectionTitle').textContent = state.keyword ? '搜索结果' : (state.category ? '分类文章' : '最新文章');
  }

  function loadArticles(reset) {
    if (state.loading) return;
    if (!reset && !state.hasMore) return;
    state.loading = true;
    var grid = $('articleGrid');
    var moreBtn = $('loadMoreBtn');
    var page = reset ? 1 : state.page + 1;

    if (reset) {
      state.page = 1;
      grid.innerHTML = skeletonHtml(6);
      $('loadMoreWrap').classList.add('hidden');
    } else {
      moreBtn.disabled = true;
      moreBtn.textContent = '加载中…';
    }

    API.getArticles({ page: page, limit: PAGE_SIZE, category: state.category, keyword: state.keyword }).then(function (res) {
      if (API.demo) $('demoBar').classList.remove('hidden');
      var list = res.list || [];
      state.page = page;
      state.total = Number(res.total) || 0;
      state.hasMore = !!res.has_more;

      if (reset) {
        if (!list.length) {
          grid.innerHTML = '<div class="empty-state" style="grid-column:1/-1"><div class="emoji">' + (state.keyword ? '🔍' : '📭') + '</div><h3>' + (state.keyword ? '没有找到相关文章' : '这里还没有文章') + '</h3><p>' + (state.keyword ? '换个关键词试试，或者浏览其他分类' : '去后台发布第一篇文章吧') + '</p></div>';
        } else {
          grid.innerHTML = list.map(function (a, i) { return cardHtml(a, i); }).join('');
        }
      } else if (list.length) {
        grid.insertAdjacentHTML('beforeend', list.map(function (a, i) { return cardHtml(a, i); }).join(''));
      }

      updateMeta();
      $('loadMoreWrap').classList.toggle('hidden', !state.hasMore);
      moreBtn.disabled = false;
      moreBtn.textContent = '加载更多';
    }).catch(function (err) {
      if (reset) {
        grid.innerHTML = '<div class="empty-state" style="grid-column:1/-1"><div class="emoji">😵</div><h3>文章加载失败</h3><p>' + esc(err.message || '请稍后重试') + '</p></div>';
      } else {
        moreBtn.textContent = '加载失败，点击重试';
      }
    }).finally(function () {
      state.loading = false;
    });
  }

  function scrollToArticles() {
    var el = $('articlesAnchor');
    if (!el) return;
    var y = el.getBoundingClientRect().top + window.pageYOffset - 76;
    window.scrollTo({ top: y, behavior: 'smooth' });
  }

  /* ---------------- 事件绑定 ---------------- */
  $('searchForm').addEventListener('submit', function (e) {
    e.preventDefault();
    state.keyword = $('searchInput').value.trim();
    loadArticles(true);
    scrollToArticles();
  });
  $('searchInput').addEventListener('search', function () {
    if (this.value.trim() === '' && state.keyword !== '') {
      state.keyword = '';
      loadArticles(true);
    }
  });
  $('loadMoreBtn').addEventListener('click', function () { loadArticles(false); });

  /* ---------------- 初始化 ---------------- */
  $('articleGrid').innerHTML = skeletonHtml(6);
  Promise.all([API.getSite(), API.getCategories()]).then(function (results) {
    applySite(results[0].site);
    renderCategories(results[1].list || []);
    loadArticles(true);
  }).catch(function (err) {
    $('articleGrid').innerHTML = '<div class="empty-state" style="grid-column:1/-1"><div class="emoji">😵</div><h3>页面初始化失败</h3><p>' + esc(err.message || '') + '</p></div>';
  });
})();
