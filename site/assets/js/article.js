/* =========================================================
   文章详情页逻辑
   ========================================================= */
(function () {
  'use strict';

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function fmtDate(s) {
    if (!s) return '—';
    var m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? m[1] + '年' + m[2] + '月' + m[3] + '日' : String(s);
  }
  function fmtViews(n) {
    n = Number(n) || 0;
    return n >= 10000 ? (n / 10000).toFixed(1) + ' 万' : String(n);
  }
  function applySite(site) {
    site = site || {};
    document.querySelectorAll('[data-site-name]').forEach(function (el) { el.textContent = site.site_name || 'iOS 资源站'; });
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
  }

  function renderError(message) {
    $('articleRoot').innerHTML = '<div class="empty-state"><div class="emoji">🧐</div><h3>文章走丢了</h3><p>' + esc(message || '文章不存在或已被删除') + '</p><p style="margin-top:18px"><a class="btn-ghost" href="./">← 返回首页</a></p></div>';
  }

  function renderArticle(a) {
    var cover = a.cover ? API.assetUrl(a.cover) : '';
    var tags = (a.tags || []).map(function (t) { return '<span class="tag">' + esc(t) + '</span>'; }).join('');
    var html =
      '<header class="article-head">' +
        '<span class="cat">' + esc(a.category_name || '未分类') + '</span>' +
        '<h1>' + esc(a.title) + '</h1>' +
        '<div class="article-meta">' +
          '<span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>' + esc(fmtDate(a.published_at || a.created_at)) + '</span>' +
          '<span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>' + fmtViews(a.views) + ' 次阅读</span>' +
        '</div>' +
      '</header>' +
      (cover ? '<div class="article-cover"><img src="' + esc(cover) + '" alt="' + esc(a.title) + '" onerror="this.parentNode.remove()"></div>' : '') +
      '<div class="article-body" id="articleBody">' + (a.content || '<p>' + esc(a.summary || '') + '</p>') + '</div>' +
      (tags ? '<div class="article-tags">' + tags + '</div>' : '') +
      '<div class="article-foot">' +
        '<a class="btn-ghost" href="./">← 返回文章列表</a>' +
        '<button class="btn-ghost" id="copyLinkBtn" type="button"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10 13a5 5 0 007.5.5l2-2a5 5 0 00-7-7l-1 1"/><path d="M14 11a5 5 0 00-7.5-.5l-2 2a5 5 0 007 7l1-1"/></svg>复制链接</button>' +
      '</div>';

    $('articleRoot').innerHTML = html;

    var copyBtn = $('copyLinkBtn');
    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        var text = location.href;
        var done = function () { copyBtn.textContent = '已复制 ✓'; setTimeout(function () { copyBtn.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10 13a5 5 0 007.5.5l2-2a5 5 0 00-7-7l-1 1"/><path d="M14 11a5 5 0 00-7.5-.5l-2 2a5 5 0 007 7l1-1"/></svg>复制链接'; }, 1800); };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done).catch(function () { window.prompt('复制链接：', text); });
        } else {
          window.prompt('复制链接：', text);
        }
      });
    }

    // 处理正文中的相对图片地址（后台 /uploads/... 补全为 API 域名）
    if (API.assetUrl && API.configured) {
      $('articleBody').querySelectorAll('img').forEach(function (img) {
        var src = img.getAttribute('src') || '';
        if (src && src.charAt(0) === '/') img.src = API.assetUrl(src);
      });
    }
  }

  /* ---------------- 阅读进度条 ---------------- */
  function updateProgress() {
    var doc = document.documentElement;
    var max = doc.scrollHeight - window.innerHeight;
    var pct = max > 0 ? Math.min(100, Math.max(0, (window.pageYOffset / max) * 100)) : 0;
    $('progressBar').style.width = pct + '%';
  }
  window.addEventListener('scroll', updateProgress, { passive: true });
  window.addEventListener('resize', updateProgress);

  /* ---------------- 初始化 ---------------- */
  var params = new URLSearchParams(location.search);
  var id = parseInt(params.get('id') || '', 10);
  if (!id || id < 1) {
    renderError('缺少文章编号');
    return;
  }

  Promise.all([API.getSite(), API.getArticle(id)]).then(function (results) {
    var site = results[0].site || {};
    var article = results[1].article;
    applySite(site);
    document.title = article.title + ' · ' + (site.site_name || 'iOS 资源站');
    var desc = document.querySelector('meta[name="description"]');
    if (desc) desc.setAttribute('content', article.summary || '');
    renderArticle(article);
    updateProgress();
  }).catch(function (err) {
    API.getSite().then(function (d) { applySite(d.site); }).catch(function () {});
    renderError(err && err.message ? err.message : '');
  });
})();
