/* =========================================================
   API 封装：优先请求宝塔后台接口，未配置或失败时回退演示数据
   ========================================================= */
(function () {
  'use strict';

  var cfg = window.SITE_CONFIG || {};
  var apiBase = String(cfg.apiBase || '').trim().replace(/\/+$/, '');
  var apiOrigin = '';
  if (apiBase) {
    try { apiOrigin = new URL(apiBase, location.href).origin; } catch (e) { apiOrigin = ''; }
  }

  var API = {
    configured: !!apiBase,
    demo: false,

    /* 把后台返回的相对地址（如 /uploads/xxx.png）补全为完整地址 */
    assetUrl: function (url) {
      if (!url) return '';
      if (/^(https?:)?\/\//i.test(url) || /^data:/i.test(url)) return url;
      if (url.charAt(0) !== '/') url = '/' + url;
      return apiOrigin ? apiOrigin + url : url;
    },

    _demo: function (fallback) {
      API.demo = true;
      return Promise.resolve(typeof fallback === 'function' ? fallback() : fallback);
    },

    _request: function (path, params) {
      var url = apiBase + path;
      if (params) {
        var qs = new URLSearchParams();
        Object.keys(params).forEach(function (k) {
          if (params[k] !== undefined && params[k] !== null && params[k] !== '') qs.append(k, params[k]);
        });
        var s = qs.toString();
        if (s) url += (url.indexOf('?') === -1 ? '?' : '&') + s;
      }
      return fetch(url, { headers: { 'Accept': 'application/json' } }).then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
      }).then(function (json) {
        if (!json || json.code !== 0) throw new Error((json && json.msg) || '接口返回异常');
        return json.data;
      });
    },

    getSite: function () {
      var demo = window.DEMO_DATA || { site: {}, categories: [], articles: [] };
      if (!apiBase) return API._demo({ site: demo.site });
      return API._request('/api/site').catch(function () { return API._demo({ site: demo.site }); });
    },

    getCategories: function () {
      var demo = window.DEMO_DATA || { categories: [] };
      if (!apiBase) return API._demo({ list: demo.categories });
      return API._request('/api/categories').catch(function () { return API._demo({ list: demo.categories }); });
    },

    getArticles: function (opts) {
      opts = opts || {};
      var demo = window.DEMO_DATA || { articles: [] };
      var demoResult = function () {
        var list = demo.articles.filter(function (a) {
          if (opts.category && Number(a.category_id) !== Number(opts.category)) return false;
          if (opts.keyword) {
            var kw = String(opts.keyword).toLowerCase();
            var hay = (a.title + ' ' + a.summary + ' ' + (a.tags || []).join(',')).toLowerCase();
            if (hay.indexOf(kw) === -1) return false;
          }
          return true;
        });
        var page = opts.page || 1, limit = opts.limit || 9;
        var sliced = list.slice((page - 1) * limit, page * limit);
        return { list: sliced, total: list.length, page: page, limit: limit, has_more: page * limit < list.length };
      };
      if (!apiBase) return API._demo(demoResult);
      return API._request('/api/articles', {
        page: opts.page || 1,
        limit: opts.limit || 9,
        category: opts.category || '',
        keyword: opts.keyword || ''
      }).catch(function () { return API._demo(demoResult); });
    },

    getArticle: function (id) {
      var demo = window.DEMO_DATA || { articles: [] };
      var demoResult = function () {
        var found = demo.articles.filter(function (a) { return Number(a.id) === Number(id); })[0];
        if (!found) throw new Error('文章不存在');
        return { article: found };
      };
      if (!apiBase) return API._demo(demoResult);
      return API._request('/api/articles/' + encodeURIComponent(id)).catch(function (err) {
        // 接口正常返回 404 时直接抛出，不兜底演示数据
        if (err && /不存在|未发布/.test(err.message)) throw err;
        return API._demo(demoResult);
      });
    }
  };

  window.API = API;
})();
