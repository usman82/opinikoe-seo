(function ($) {
  'use strict';

  function stripHtmlSafe(html) {
    var tpl = document.createElement('template');
    tpl.innerHTML = String(html || '');
    return (tpl.content.textContent || '').trim();
  }

  var POWER_WORDS = ['lengkap', 'terbaik', 'panduan', 'rahasia', 'ampuh', 'mudah', 'penting', 'wajib', 'terbaru', 'fakta', 'analisis', 'solusi', 'tips', 'kritis', 'mendalam', 'eksotisme', 'best', 'guide', 'complete'];
  var STOPWORDS = {
    'dan': 1, 'yang': 1, 'di': 1, 'ke': 1, 'dari': 1, 'untuk': 1, 'dengan': 1, 'ini': 1, 'itu': 1,
    'pada': 1, 'adalah': 1, 'atau': 1, 'sebagai': 1, 'dalam': 1, 'akan': 1, 'juga': 1, 'sudah': 1,
    'dapat': 1, 'bisa': 1, 'oleh': 1, 'karena': 1, 'agar': 1, 'saat': 1, 'lebih': 1, 'tidak': 1,
    'ada': 1, 'secara': 1, 'serta': 1, 'hingga': 1, 'bagi': 1, 'para': 1, 'kita': 1, 'kami': 1,
    'anda': 1, 'mereka': 1, 'sebuah': 1, 'satu': 1, 'dua': 1, 'the': 1, 'and': 1, 'for': 1, 'with': 1,
    'in': 1, 'on': 1, 'of': 1, 'to': 1, 'is': 1, 'are': 1, 'this': 1, 'that': 1
  };

  function suggestKeywords(title, content, existingKws) {
    var box = $('#opinikoe-kw-suggestions');
    if (!box.length) return;

    var cleanBody = stripHtml(content).toLowerCase().replace(/[^a-z0-9\s]/g, ' ');
    var cleanTitle = (title || '').toLowerCase().replace(/[^a-z0-9\s]/g, ' ');
    var headingsText = (content.match(/<h[23][^>]*>.*?<\/h[23]>/gi) || []).map(stripHtml).join(' ').toLowerCase().replace(/[^a-z0-9\s]/g, ' ');

    var scores = {};
    function addPhrases(text, weight) {
      var tokens = text.split(/\s+/).filter(function (t) { return t.length >= 3 && !STOPWORDS[t] && !/^\d+$/.test(t); });
      for (var i = 0; i < tokens.length; i++) {
        if (i + 1 < tokens.length) {
          var bi = tokens[i] + ' ' + tokens[i + 1];
          scores[bi] = (scores[bi] || 0) + weight * 1.6;
        }
        if (i + 2 < tokens.length) {
          var tri = tokens[i] + ' ' + tokens[i + 1] + ' ' + tokens[i + 2];
          scores[tri] = (scores[tri] || 0) + weight * 2.0;
        }
        scores[tokens[i]] = (scores[tokens[i]] || 0) + weight * 0.6;
      }
    }

    addPhrases(cleanTitle, 4);
    addPhrases(headingsText, 2.5);
    addPhrases(cleanBody, 1);

    var existingLower = existingKws.map(function (k) { return k.toLowerCase(); });
    var ranked = Object.keys(scores)
      .filter(function (k) { return existingLower.indexOf(k) === -1 && scores[k] >= 3; })
      .sort(function (a, b) { return scores[b] - scores[a]; })
      .slice(0, 5);

    box.empty();
    if (!ranked.length) {
      box.html('<small style="color:#8c8f94;">Tulis judul & isi artikel untuk melihat rekomendasi keyword...</small>');
      return;
    }
    ranked.forEach(function (kw) {
      var chip = $('<button type="button" class="button button-small" style="font-size:11px;border-radius:12px;">+ ' + $('<div>').text(kw).html() + '</button>');
      chip.on('click', function () {
        var cur = getKeywords();
        if (cur.length < 5 && cur.indexOf(kw) === -1) {
          cur.push(kw);
          $('#opinikoe_focus_keyword').val(cur.join(', '));
          renderKeywordPills();
          runAnalysis();
        }
      });
      box.append(chip);
    });
  }

  function getEditorData() {
    if (window.wp && wp.data && wp.data.select('core/editor')) {
      var editor = wp.data.select('core/editor');
      return {
        title: editor.getEditedPostAttribute('title') || '',
        content: editor.getEditedPostAttribute('content') || '',
        slug: editor.getEditedPostAttribute('slug') || '',
        featuredMedia: editor.getEditedPostAttribute('featured_media') || 0
      };
    }
    var classicTitle = $('#title').val() || '';
    var classicContent = $('#content').val() || '';
    var classicSlug = $('#post_name').val() || $('#editable-post-name-full').text() || '';
    if (window.tinymce && tinymce.get('content')) {
      classicContent = tinymce.get('content').getContent() || classicContent;
    }
    return { title: classicTitle, content: classicContent, slug: classicSlug, featuredMedia: 0 };
  }

  function stripHtml(html) {
    var tmp = document.createElement('div');
    tmp.innerHTML = html;
    return (tmp.textContent || tmp.innerText || '').trim();
  }

  function countWords(text) {
    var clean = text.trim();
    return clean ? clean.split(/\s+/).length : 0;
  }

  function getKeywords() {
    var raw = ($('#opinikoe_focus_keyword').val() || '').trim();
    if (!raw) return [];
    return raw.split(',').map(function (k) { return k.trim(); }).filter(Boolean).slice(0, 5);
  }

  function renderKeywordPills() {
    var kws = getKeywords();
    var container = $('#opinikoe-kw-pills');
    container.empty();
    kws.forEach(function (kw, idx) {
      var pill = $('<span class="opinikoe-kw-pill' + (idx === 0 ? ' is-primary' : '') + '"></span>');
      pill.text((idx === 0 ? '★ ' : '') + kw);
      var btn = $('<button type="button" aria-label="Hapus">&times;</button>').on('click', function () {
        var next = getKeywords().filter(function (_, i) { return i !== idx; });
        $('#opinikoe_focus_keyword').val(next.join(', '));
        renderKeywordPills();
        runAnalysis();
      });
      pill.append(btn);
      container.append(pill);
    });
  }

  function updateToolbarBadge(score) {
    var color = score >= 80 ? '#16a34a' : (score >= 50 ? '#d97706' : '#dc2626');
    var btn = $('#opinikoe-toolbar-score');
    if (!btn.length) {
      var target = $('.edit-post-header__settings, .editor-header__settings').first();
      if (target.length) {
        btn = $('<button type="button" id="opinikoe-toolbar-score" style="padding:5px 10px;border-radius:4px;border:none;color:#fff;font-weight:700;font-size:12px;cursor:pointer;margin-right:6px;"></button>');
        btn.on('click', function () {
          if (window.wp && wp.data) {
            var ep = wp.data.dispatch('core/edit-post');
            if (ep && ep.openGeneralSidebar) {
              ep.openGeneralSidebar('opinikoe-seo/opinikoe-sidebar');
              setTimeout(mountGridIntoSidebar, 100);
              return;
            }
            var iface = wp.data.dispatch('core/interface');
            if (iface && iface.enableComplementaryArea) {
              iface.enableComplementaryArea('core/edit-post', 'opinikoe-seo/opinikoe-sidebar');
              setTimeout(mountGridIntoSidebar, 100);
              return;
            }
          }
          var box = $('#opinikoe_seo_metabox');
          if (box.length) {
            box.removeClass('closed');
            box[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
          }
        });
        target.prepend(btn);
      }
    }
    if (btn.length) {
      btn.text('SEO ' + score + ' / 100').css('background', color);
    }
  }

  function renderGroup(listId, badgeId, checks) {
    var passed = checks.filter(function (c) { return c.ok; }).length;
    var total = checks.length;
    var badge = $(badgeId);
    if (passed === total) {
      badge.text('✓ All Good').css('background', '#16a34a');
    } else {
      badge.text((total - passed) + ' Perlu Cek').css('background', passed > 0 ? '#d97706' : '#dc2626');
    }
    var html = checks.map(function (c) {
      var icon = c.ok ? '<span style="color:#16a34a;font-weight:bold;">&#10003;</span> ' : '<span style="color:#dc2626;font-weight:bold;">&#10007;</span> ';
      return '<li>' + icon + $('<div>').text(c.text).html() + '</li>';
    }).join('');
    $(listId).html(html);
  }

  function runAnalysis() {
    var data = getEditorData();
    var cfg = window.opinikoeSeoEditor || { siteName: '', separator: '–', homeUrl: '' };
    var rawTitle = ($('#opinikoe_seo_title').val() || '').trim();
    var seoTitle = rawTitle ? rawTitle.replace(/%title%/g, data.title).replace(/%sitename%/g, cfg.siteName).replace(/%sep%/g, cfg.separator) : (data.title ? data.title + ' ' + cfg.separator + ' ' + cfg.siteName : '');
    var metaDesc = ($('#opinikoe_seo_description').val() || '').trim();
    var kws = getKeywords();
    var primaryKw = kws.length ? kws[0].toLowerCase() : '';
    var kwSlug = primaryKw.replace(/\s+/g, '-');

    // Update SERP Preview & Bars.
    $('#opinikoe-serp-title').text(seoTitle || 'Judul Artikel');
    $('#opinikoe-serp-desc').text(metaDesc || (stripHtml(data.content).slice(0, 155) || 'Cuplikan meta description...'));
    var slugInput = $('#opinikoe_seo_slug');
    var activeSlug = data.slug || (slugInput.length ? slugInput.val() : '');
    if (slugInput.length && !slugInput.is(':focus') && data.slug) {
      slugInput.val(data.slug);
    }
    if (activeSlug) {
      $('#opinikoe-serp-url').text(cfg.homeUrl + activeSlug + '/');
    }
    var slugLen = (cfg.homeUrl + activeSlug + '/').length;
    $('#opinikoe-slug-count').text(slugLen + ' / 75');
    $('#opinikoe-slug-bar').css({ width: Math.min(100, Math.round((slugLen / 75) * 100)) + '%', background: slugLen <= 75 ? '#22c55e' : '#ef4444' });

    suggestKeywords(data.title, data.content, kws);

    var titleLen = seoTitle.length;
    $('#opinikoe-title-count').text(titleLen + ' / 60');
    $('#opinikoe-title-bar').css({ width: Math.min(100, Math.round((titleLen / 60) * 100)) + '%', background: (titleLen >= 30 && titleLen <= 65) ? '#22c55e' : '#ef4444' });

    var descLen = metaDesc.length;
    $('#opinikoe-desc-count').text(descLen + ' / 160');
    $('#opinikoe-desc-bar').css({ width: Math.min(100, Math.round((descLen / 160) * 100)) + '%', background: (descLen >= 110 && descLen <= 165) ? '#22c55e' : '#ef4444' });

    var plainText = stripHtml(data.content);
    var lowerText = plainText.toLowerCase();
    var words = plainText ? plainText.split(/\s+/) : [];
    var wordCount = words.length;
    var first10Pct = words.slice(0, Math.max(30, Math.round(wordCount * 0.1))).join(' ').toLowerCase();

    var basic = [], additional = [], titleRead = [], contentRead = [];
    var score = 0;

    // --- 1. Basic SEO (45 pts) ---
    var kwInTitle = primaryKw && seoTitle.toLowerCase().indexOf(primaryKw) !== -1;
    if (kwInTitle) score += 10;
    basic.push({ ok: !!kwInTitle, text: primaryKw ? (kwInTitle ? 'Focus Keyword ada di SEO Title.' : 'Tambahkan Focus Keyword di SEO Title.') : 'Isi Focus Keyword utama terlebih dahulu.' });

    var kwInDesc = primaryKw && metaDesc.toLowerCase().indexOf(primaryKw) !== -1;
    if (kwInDesc) score += 8;
    basic.push({ ok: !!kwInDesc, text: kwInDesc ? 'Focus Keyword ada di Meta Description.' : 'Sertakan Focus Keyword di Meta Description.' });

    var kwInSlug = primaryKw && data.slug && data.slug.toLowerCase().indexOf(kwSlug) !== -1;
    if (kwInSlug) score += 7;
    basic.push({ ok: !!kwInSlug, text: kwInSlug ? 'Focus Keyword digunakan di URL/Slug.' : 'Gunakan Focus Keyword pada URL/Slug artikel.' });

    var kwInFirst10 = primaryKw && first10Pct.indexOf(primaryKw) !== -1;
    if (kwInFirst10) score += 7;
    basic.push({ ok: !!kwInFirst10, text: kwInFirst10 ? 'Focus Keyword muncul di 10% awal konten.' : 'Letakkan Focus Keyword di 10% awal konten.' });

    var kwInContent = primaryKw && lowerText.indexOf(primaryKw) !== -1;
    if (kwInContent) score += 5;
    basic.push({ ok: !!kwInContent, text: kwInContent ? 'Focus Keyword ditemukan di dalam konten.' : 'Focus Keyword belum muncul di isi artikel.' });

    var goodLen = wordCount >= 600;
    if (goodLen) score += 8; else if (wordCount >= 300) score += 4;
    basic.push({ ok: goodLen, text: 'Panjang konten ' + wordCount + ' kata' + (goodLen ? ' (Bagus!).' : ' (Targetkan >= 600 kata).') });

    // --- 2. Additional & AI Overviews 2026 (35 pts) ---
    var headings = data.content.match(/<h[23][^>]*>.*?<\/h[23]>/gi) || [];
    var kwInHeading = primaryKw && headings.some(function (h) { return stripHtml(h).toLowerCase().indexOf(primaryKw) !== -1; });
    if (kwInHeading) score += 5;
    additional.push({ ok: !!kwInHeading, text: kwInHeading ? 'Focus Keyword ditemukan di Subheading (H2/H3).' : 'Sertakan Focus Keyword di minimal 1 Subheading (H2/H3).' });

    var imgTags = data.content.match(/<img\s+[^>]*>/gi) || [];
    var kwInAlt = primaryKw && imgTags.some(function (tag) {
      var m = tag.match(/\balt\s*=\s*["']([^"']+)["']/i);
      return m && m[1].toLowerCase().indexOf(primaryKw) !== -1;
    });
    if (kwInAlt) score += 4;
    additional.push({ ok: !!kwInAlt, text: kwInAlt ? 'Focus Keyword ada di atribut Alt gambar.' : 'Tambahkan Focus Keyword di Alt gambar.' });

    var kwCount = 0;
    if (primaryKw) {
      var re = new RegExp(primaryKw.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'gi');
      kwCount = (plainText.match(re) || []).length;
    }
    var density = wordCount > 0 ? ((kwCount / wordCount) * 100).toFixed(2) : '0.00';
    var goodDensity = parseFloat(density) >= 0.4 && parseFloat(density) <= 2.5;
    if (goodDensity) score += 4;
    additional.push({ ok: goodDensity, text: 'Keyword Density ' + density + '% (' + kwCount + 'x muncul; ideal 0.4%–2.5%).' });

    var hasInternal = data.content.indexOf(window.location.host) !== -1 || /href=["']\/[^"']+["']/i.test(data.content);
    if (hasInternal) score += 5;
    additional.push({ ok: hasInternal, text: hasInternal ? 'Ada internal link ke artikel lain di situs ini.' : 'Tambahkan internal link ke artikel terkait.' });

    var extLinks = data.content.match(/<a\s+[^>]*href=["'](https?:\/\/[^"']+)["'][^>]*>/gi) || [];
    var hasDoFollowExt = extLinks.some(function (a) {
      return a.indexOf(window.location.host) === -1 && !/\brel\s*=\s*["'][^"']*nofollow/i.test(a);
    });
    if (hasDoFollowExt) score += 4;
    additional.push({ ok: hasDoFollowExt, text: hasDoFollowExt ? 'Terdapat external link DoFollow ke sumber referensi.' : 'Tambahkan minimal 1 external link sumber tepercaya.' });

    var answerRegex = /<h[23][^>]*>.*?<\/h[23]>\s*(?:<!--.*?-->\s*)*<p[^>]*>([\s\S]*?)<\/p>/gi;
    var mAns, hasOptimalAnswer = false;
    while ((mAns = answerRegex.exec(data.content)) !== null) {
      var wc = countWords(stripHtml(mAns[1]));
      if (wc >= 35 && wc <= 75) { hasOptimalAnswer = true; break; }
    }
    if (hasOptimalAnswer) score += 8;
    additional.push({ ok: hasOptimalAnswer, text: hasOptimalAnswer ? '[AIO 2026] Pola Answer-First optimal (H2/H3 + jawaban 35–75 kata).' : '[AIO 2026] Buat H2/H3 diikuti paragraf jawaban padat 35–75 kata.' });

    var hasListOrTable = /<(ul|ol|table)\b/i.test(data.content);
    if (hasListOrTable) score += 5;
    additional.push({ ok: hasListOrTable, text: hasListOrTable ? '[GEO 2026] Terdapat List/Tabel yang mudah dikutip AI.' : '[GEO 2026] Tambahkan poin List atau Tabel.' });

    // --- 3. Title Readability (10 pts) ---
    var kwAtStart = primaryKw && seoTitle.toLowerCase().indexOf(primaryKw) >= 0 && seoTitle.toLowerCase().indexOf(primaryKw) <= 15;
    if (kwAtStart) score += 4;
    titleRead.push({ ok: !!kwAtStart, text: kwAtStart ? 'Focus Keyword berada di awal SEO Title.' : 'Usahakan Focus Keyword di awal judul.' });

    var hasPower = POWER_WORDS.some(function (w) { return seoTitle.toLowerCase().indexOf(w) !== -1; });
    if (hasPower) score += 3;
    titleRead.push({ ok: hasPower, text: hasPower ? 'Judul mengandung kata pemicu/power word.' : 'Tambahkan kata pemicu (misal: Panduan, Lengkap, Fakta).' });

    var hasNumber = /\d/.test(seoTitle);
    if (hasNumber) score += 3;
    titleRead.push({ ok: hasNumber, text: hasNumber ? 'SEO Title mengandung angka.' : 'Tambahkan angka di judul (jika relevan).' });

    // --- 4. Content Readability (10 pts) ---
    var hasSubheadings = headings.length >= 2;
    if (hasSubheadings) score += 4;
    contentRead.push({ ok: hasSubheadings, text: hasSubheadings ? 'Struktur artikel memakai subheading (H2/H3) yang rapi.' : 'Bagi artikel dengan minimal 2 subheading (H2/H3).' });

    var paras = data.content.match(/<p[^>]*>[\s\S]*?<\/p>/gi) || [];
    var hasLongPara = paras.some(function (p) { return countWords(stripHtml(p)) > 150; });
    if (!hasLongPara && paras.length > 0) score += 3;
    contentRead.push({ ok: !hasLongPara && paras.length > 0, text: !hasLongPara ? 'Paragraf ringkas & nyaman dibaca di HP.' : 'Ada paragraf > 150 kata, pecah agar nyaman dibaca di HP.' });

    var hasMedia = imgTags.length > 0 || data.featuredMedia > 0;
    if (hasMedia) score += 3;
    contentRead.push({ ok: hasMedia, text: hasMedia ? 'Konten memiliki gambar/media pendukung.' : 'Tambahkan gambar atau Featured Image.' });

    // Render all groups & score badges.
    renderGroup('#opinikoe-list-basic', '#opinikoe-badge-basic', basic);
    renderGroup('#opinikoe-list-additional', '#opinikoe-badge-additional', additional);
    renderGroup('#opinikoe-list-title', '#opinikoe-badge-title', titleRead);
    renderGroup('#opinikoe-list-content', '#opinikoe-badge-content', contentRead);

    var badgeColor = score >= 80 ? '#16a34a' : (score >= 50 ? '#d97706' : '#dc2626');
    $('#opinikoe-seo-score-badge').text(score + ' / 100').css('background', badgeColor);
    updateToolbarBadge(score);
    syncMetaboxMirrors();
  }

  function runTermAnalysis() {
    var cfg = window.opinikoeSeoEditor || { siteName: '', separator: '–', homeUrl: '' };
    var termName = ($('#name').val() || '').trim();
    var termSlug = ($('#slug').val() || '').trim();
    var rawTitle = ($('#opinikoe_seo_title').val() || '').trim();
    var seoTitle = rawTitle ? rawTitle.replace(/%term%/g, termName).replace(/%sitename%/g, cfg.siteName).replace(/%sep%/g, cfg.separator) : (termName ? termName + ' ' + cfg.separator + ' ' + cfg.siteName : '');
    var metaDesc = ($('#opinikoe_seo_description').val() || $('#description').val() || '').trim();
    var kws = getKeywords();
    var primaryKw = kws.length ? kws[0].toLowerCase() : '';
    var kwSlug = primaryKw.replace(/\s+/g, '-');

    $('#opinikoe-serp-title').text(seoTitle || termName);
    $('#opinikoe-serp-desc').text(metaDesc || 'Deskripsi kategori akan tampil di sini...');
    if (termSlug) {
      $('#opinikoe-serp-url').text(cfg.homeUrl + termSlug + '/');
    }
    $('#opinikoe-title-count').text(seoTitle.length + ' / 60');
    $('#opinikoe-desc-count').text(metaDesc.length + ' / 160');

    var kwInTitle = primaryKw && seoTitle.toLowerCase().indexOf(primaryKw) !== -1;
    var kwInDesc = primaryKw && metaDesc.toLowerCase().indexOf(primaryKw) !== -1;
    var kwInSlug = primaryKw && termSlug.toLowerCase().indexOf(kwSlug) !== -1;

    renderGroup('#opinikoe-list-basic', '#opinikoe-badge-basic', [
      { ok: !!kwInTitle, text: primaryKw ? (kwInTitle ? 'Focus Keyword digunakan di SEO Title.' : 'Tambahkan Focus Keyword di SEO Title.') : 'Isi Focus Keyword kategori.' },
      { ok: !!kwInDesc, text: kwInDesc ? 'Focus Keyword digunakan di Meta Description.' : 'Sertakan Focus Keyword di Meta Description.' },
      { ok: !!kwInSlug, text: kwInSlug ? 'Focus Keyword digunakan di URL/Slug kategori.' : 'Gunakan Focus Keyword di Slug kategori.' }
    ]);
  }

  function initOpinikoeAnalyzer() {
    var isPostBox = $('#opinikoe_seo_metabox').length > 0;
    var isTermBox = $('#opinikoe_term_seo_box').length > 0;
    if (!isPostBox && !isTermBox) return false;

    renderKeywordPills();
    try {
      if (isTermBox) {
        runTermAnalysis();
      } else {
        runAnalysis();
      }
    } catch (err) {
      if (window.console && console.error) console.error('Opinikoe SEO:', err);
    }
    return true;
  }

  function openEditSnippetModal() {
    $('#opinikoe-snippet-modal').remove();
    var isTerm = $('#opinikoe_term_seo_box').length > 0;
    var hasSlugField = $('#opinikoe_seo_slug').length > 0;
    var ed = isTerm ? { title: $('#name').val() || '', content: $('#description').val() || '', slug: $('#slug').val() || '' } : getEditorData();
    var curTitle = $('#opinikoe_seo_title').val() || '';
    var curDesc = $('#opinikoe_seo_description').val() || '';
    var curSlug = hasSlugField ? ($('#opinikoe_seo_slug').val() || ed.slug || '') : '';
    var postTitle = ed.title || '';
    var baseSerpUrl = ($('#opinikoe-serp-url').text() || window.location.origin + '/').replace(/\/[^\/]*\/?$/, '/');

    var overlay = $('<div id="opinikoe-snippet-modal" style="position:fixed;inset:0;background:rgba(15,23,42,0.58);z-index:100100;display:flex;align-items:center;justify-content:center;padding:16px;"></div>');
    var modal = $('<div style="background:#fff;border-radius:10px;max-width:740px;width:100%;max-height:90vh;overflow-y:auto;padding:22px;box-shadow:0 20px 45px rgba(0,0,0,0.28);"></div>');

    var head = $('<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;border-bottom:1px solid #e5e7eb;padding-bottom:10px;"><strong style="font-size:16px;">✏️ Edit Snippet &amp; Preview SERP</strong></div>');
    var closeBtn = $('<button type="button" class="button">× Tutup</button>').on('click', function () { overlay.remove(); });
    head.append(closeBtn);
    modal.append(head);

    // Live SERP Preview inside modal.
    var serpBox = $('<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:14px;margin-bottom:14px;"></div>');
    var serpHead = $('<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;"><span style="font-size:12px;font-weight:600;color:#475569;">Preview Google SERP</span></div>');
    var modeWrap = $('<div style="display:flex;gap:4px;"></div>');
    var deskBtn = $('<button type="button" class="button button-small button-primary">Desktop</button>');
    var mobBtn = $('<button type="button" class="button button-small">Mobile</button>');
    var serpPreviewInner = $('<div></div>');
    deskBtn.on('click', function () {
      deskBtn.addClass('button-primary'); mobBtn.removeClass('button-primary');
      serpPreviewInner.css('max-width', '100%');
    });
    mobBtn.on('click', function () {
      mobBtn.addClass('button-primary'); deskBtn.removeClass('button-primary');
      serpPreviewInner.css('max-width', '360px');
    });
    modeWrap.append(deskBtn, mobBtn);
    serpHead.append(modeWrap);
    serpBox.append(serpHead);

    var mSerpUrl = $('<div style="color:#202124;font-size:12px;margin-bottom:2px;word-break:break-all;"></div>');
    var mSerpTitle = $('<div style="color:#1a0dab;font-size:19px;line-height:1.3;font-weight:500;margin-bottom:4px;"></div>');
    var mSerpDesc = $('<div style="color:#4d5156;font-size:13px;line-height:1.45;"></div>');
    serpPreviewInner.append(mSerpUrl, mSerpTitle, mSerpDesc);
    serpBox.append(serpPreviewInner);
    modal.append(serpBox);

    // SEO Title field.
    var titleRow = $('<div style="margin-bottom:12px;"></div>');
    var titleCount = $('<span style="float:right;font-size:12px;"></span>');
    var titleLabel = $('<label style="display:block;margin-bottom:4px;"><strong>SEO Title</strong></label>').append(titleCount);
    var titleInput = $('<input type="text" class="widefat" placeholder="%title% %sep% %sitename%" />').val(curTitle);
    var titleBar = $('<div style="height:5px;background:#e5e7eb;border-radius:4px;overflow:hidden;margin-top:4px;"><span style="display:block;height:100%;width:0%;"></span></div>');
    titleRow.append(titleLabel, titleInput, titleBar);
    modal.append(titleRow);

    // Permalink (Slug) field.
    var slugInput = null;
    if (hasSlugField) {
      var slugRow = $('<div style="margin-bottom:12px;"></div>');
      var slugCount = $('<span style="float:right;font-size:12px;"></span>');
      var slugLabel = $('<label style="display:block;margin-bottom:4px;"><strong>Permalink (Slug URL)</strong></label>').append(slugCount);
      slugInput = $('<input type="text" class="widefat" placeholder="contoh-slug-artikel" />').val(curSlug);
      var slugBar = $('<div style="height:5px;background:#e5e7eb;border-radius:4px;overflow:hidden;margin-top:4px;"><span style="display:block;height:100%;width:0%;"></span></div>');
      slugRow.append(slugLabel, slugInput, slugBar);
      modal.append(slugRow);
    }

    // Meta Description field.
    var descRow = $('<div style="margin-bottom:14px;"></div>');
    var descCount = $('<span style="float:right;font-size:12px;"></span>');
    var descLabel = $('<label style="display:block;margin-bottom:4px;"><strong>Meta Description</strong></label>').append(descCount);
    var descInput = $('<textarea rows="3" class="widefat" placeholder="Ringkasan padat 120–160 karakter..."></textarea>').val(curDesc);
    var descBar = $('<div style="height:5px;background:#e5e7eb;border-radius:4px;overflow:hidden;margin-top:4px;"><span style="display:block;height:100%;width:0%;"></span></div>');
    descRow.append(descLabel, descInput, descBar);
    modal.append(descRow);

    function refreshModalPreview() {
      var tVal = titleInput.val().trim() || postTitle || 'Judul Artikel';
      var dVal = descInput.val().trim() || 'Cuplikan meta description akan tampil di sini...';
      var sVal = slugInput ? slugInput.val().toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '') : '';

      mSerpTitle.text(tVal);
      mSerpDesc.text(dVal);
      mSerpUrl.text(hasSlugField && sVal ? (baseSerpUrl + sVal + '/') : ($('#opinikoe-serp-url').text() || baseSerpUrl));

      var tLen = tVal.length;
      titleCount.text(tLen + ' / 60');
      titleBar.find('span').css({ width: Math.min(100, Math.round((tLen / 65) * 100)) + '%', background: (tLen >= 30 && tLen <= 60) ? '#22c55e' : (tLen > 60 ? '#ef4444' : '#f59e0b') });

      if (slugInput) {
        var sLen = sVal.length;
        slugCount.text(sLen + ' / 75');
        slugBar.find('span').css({ width: Math.min(100, Math.round((sLen / 75) * 100)) + '%', background: (sLen > 0 && sLen <= 75) ? '#22c55e' : '#ef4444' });
      }

      var dLen = (descInput.val() || '').trim().length;
      descCount.text(dLen + ' / 160');
      descBar.find('span').css({ width: Math.min(100, Math.round((dLen / 165) * 100)) + '%', background: (dLen >= 110 && dLen <= 160) ? '#22c55e' : (dLen > 160 ? '#ef4444' : '#f59e0b') });
    }

    titleInput.on('input', refreshModalPreview);
    descInput.on('input', refreshModalPreview);
    if (slugInput) slugInput.on('input', refreshModalPreview);
    refreshModalPreview();

    // AI Recommendation box for Permalink & Meta Description.
    var aiBox = $('<div style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;padding:12px;margin-bottom:16px;"></div>');
    var aiTop = $('<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;"><strong>✨ Rekomendasi AI (SEO Title, Permalink &amp; Meta Description)</strong></div>');
    var aiBtn = $('<button type="button" class="button button-secondary">Buat Rekomendasi AI</button>');
    var aiResults = $('<div style="margin-top:10px;font-size:13px;"></div>');
    aiTop.append(aiBtn);
    aiBox.append(aiTop, aiResults);
    modal.append(aiBox);

    var cfg = window.opinikoeSeoEditor || {};
    if (!cfg.aiEnabled) {
      aiBtn.prop('disabled', true);
      aiResults.html('<span style="color:#64748b;">Asisten AI belum aktif. Aktifkan di menu <strong>Opinikoe SEO &gt; 4. Asisten AI</strong> untuk memakai rekomendasi otomatis.</span>');
    }

    aiBtn.on('click', function () {
      aiBtn.prop('disabled', true).text('Meminta saran AI...');
      aiResults.html('<span style="color:#64748b;">Sedang menganalisis judul &amp; konten...</span>');
      $.post(cfg.ajaxUrl || window.ajaxurl, {
        action: 'opinikoe_ai_snippet',
        nonce: cfg.aiNonce || '',
        title: titleInput.val() || postTitle,
        content: ed.content || '',
        keyword: getKeywords().join(', ')
      }).done(function (res) {
        if (!res || !res.success || !res.data) {
          aiResults.empty().append($('<div style="color:#b91c1c;"></div>').text((res && res.data && res.data.message) ? res.data.message : 'Gagal memuat rekomendasi AI.'));
          return;
        }
        var d = res.data;
        aiResults.empty();
        if (Array.isArray(d.titles) && d.titles.length) {
          var tWrap = $('<div style="margin-bottom:10px;"><strong>Pilih SEO Title (maks 60 karakter):</strong><div style="display:grid;gap:6px;margin-top:6px;"></div></div>');
          d.titles.forEach(function (tt) {
            var card = $('<div style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:7px 10px;display:flex;justify-content:space-between;align-items:center;gap:10px;"></div>');
            card.append($('<span style="flex:1;"></span>').text(tt + ' (' + tt.length + ' kar.)'));
            card.append($('<button type="button" class="button button-small button-primary">Pakai</button>').on('click', function () {
              titleInput.val(tt).trigger('input');
              tWrap.find('button').text('Pakai');
              $(this).text('✓ Dipakai');
            }));
            tWrap.find('div').first().append(card);
          });
          aiResults.append(tWrap);
        }
        if (slugInput && Array.isArray(d.slugs) && d.slugs.length) {
          var sWrap = $('<div style="margin-bottom:10px;"><strong>Pilih Permalink (klik untuk pakai):</strong><div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;"></div></div>');
          d.slugs.forEach(function (sl) {
            var pill = $('<button type="button" class="button button-small"></button>').text('/' + sl + '/').on('click', function () {
              slugInput.val(sl).trigger('input');
              sWrap.find('button').removeClass('button-primary');
              $(this).addClass('button-primary');
            });
            sWrap.find('div').append(pill);
          });
          aiResults.append(sWrap);
        }
        if (Array.isArray(d.metas) && d.metas.length) {
          var mWrap = $('<div><strong>Pilih Meta Description (maks 155 karakter):</strong><div style="display:grid;gap:6px;margin-top:6px;"></div></div>');
          d.metas.forEach(function (mt) {
            var card = $('<div style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:8px 10px;display:flex;justify-content:space-between;align-items:center;gap:10px;"></div>');
            card.append($('<span style="flex:1;"></span>').text(mt + ' (' + mt.length + ' kar.)'));
            card.append($('<button type="button" class="button button-small button-primary">Pakai</button>').on('click', function () {
              descInput.val(mt).trigger('input');
              mWrap.find('button').text('Pakai');
              $(this).text('✓ Dipakai');
            }));
            mWrap.find('div').first().append(card);
          });
          aiResults.append(mWrap);
        }
      }).fail(function () {
        aiResults.html('<div style="color:#b91c1c;">Gagal menghubungi server WordPress.</div>');
      }).always(function () {
        aiBtn.prop('disabled', false).text('Buat Rekomendasi AI');
      });
    });

    // Footer: Batal + Simpan & Tutup.
    var footer = $('<div style="display:flex;justify-content:flex-end;gap:8px;border-top:1px solid #e5e7eb;padding-top:12px;"></div>');
    var cancelBtn = $('<button type="button" class="button">Batal</button>').on('click', function () { overlay.remove(); });
    var saveBtn = $('<button type="button" class="button button-primary">Simpan &amp; Tutup</button>').on('click', function () {
      $('#opinikoe_seo_title').val(titleInput.val());
      $('#opinikoe_seo_description').val(descInput.val());
      if (slugInput) {
        var cleanSlug = slugInput.val().toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '');
        $('#opinikoe_seo_slug').val(cleanSlug).trigger('change');
      }
      syncMetaboxMirrors();
      isTerm ? runTermAnalysis() : runAnalysis();
      overlay.remove();
    });
    footer.append(cancelBtn, saveBtn);
    modal.append(footer);

    overlay.append(modal).on('click', function (ev) {
      if (ev.target === overlay[0]) overlay.remove();
    });
    $('body').append(overlay);
  }

  $(document).on('click', '#opinikoe-toggle-snippet', function (e) {
    e.preventDefault();
    openEditSnippetModal();
  });

  $(document).on('click', '.opinikoe-preview-mode', function (e) {
    e.preventDefault();
    $('.opinikoe-preview-mode').removeClass('is-active button-primary');
    $(this).addClass('is-active button-primary');
    $('#opinikoe-serp-card').toggleClass('is-mobile', $(this).data('mode') === 'mobile');
  });

  $(document).on('keydown', '#opinikoe_kw_input', function (e) {
    if (e.key === 'Enter' || e.key === ',') {
      e.preventDefault();
      var val = $(this).val().replace(/,/g, '').trim();
      if (val) {
        var kws = getKeywords();
        if (kws.length < 5 && kws.indexOf(val) === -1) {
          kws.push(val);
          $('#opinikoe_focus_keyword').val(kws.join(', '));
          renderKeywordPills();
          $('#opinikoe_term_seo_box').length ? runTermAnalysis() : runAnalysis();
        }
        $(this).val('');
      }
    }
  });

  $(document).on('input keyup change', '#opinikoe_seo_slug', function () {
    var cleanSlug = $(this).val().toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/^-+/, '');
    if (window.wp && wp.data && wp.data.dispatch) {
      wp.data.dispatch('core/editor').editPost({ slug: cleanSlug });
    } else if ($('#post_name').length) {
      $('#post_name').val(cleanSlug);
    }
    runAnalysis();
  });

  $(document).on('input keyup change', '#opinikoe_seo_title, #opinikoe_seo_description, #title, #content, #name, #slug, #description', function () {
    $('#opinikoe_term_seo_box').length ? runTermAnalysis() : runAnalysis();
  });

  $(document).ready(function () {
    if (!initOpinikoeAnalyzer()) {
      var tries = 0;
      var waitTimer = setInterval(function () {
        tries++;
        if (initOpinikoeAnalyzer() || tries > 20) {
          clearInterval(waitTimer);
        }
      }, 300);
    }

    if (window.wp && wp.data && wp.data.subscribe) {
      var lastTimer = null;
      wp.data.subscribe(function () {
        clearTimeout(lastTimer);
        lastTimer = setTimeout(function () {
          if ($('#opinikoe_seo_metabox').length) runAnalysis();
        }, 450);
      });
    }
  });

  // --- AI SEO Optimizer & Paragraph Reviewer ---
  var lastSelectedBlockId = null;

  function getSelectedParagraph(passedText) {
    lastSelectedBlockId = null;
    if (window.wp && wp.data && wp.data.select('core/block-editor')) {
      var block = wp.data.select('core/block-editor').getSelectedBlock();
      if (block && block.clientId) {
        lastSelectedBlockId = block.clientId;
        if (passedText && passedText.trim().length >= 15) {
          return passedText.trim();
        }
        if (block.attributes && block.attributes.content !== undefined && block.attributes.content !== null) {
          var rawContent = typeof block.attributes.content === 'string'
            ? block.attributes.content
            : (block.attributes.content.text || String(block.attributes.content));
          var stripped = stripHtml(rawContent);
          if (stripped) return stripped;
        }
      }
    }
    if (passedText && passedText.trim()) {
      return passedText.trim();
    }
    var canvas = document.querySelector('iframe[name="editor-canvas"]');
    if (canvas && canvas.contentWindow && canvas.contentWindow.getSelection) {
      var iframeSel = canvas.contentWindow.getSelection().toString().trim();
      if (iframeSel) return iframeSel;
    }
    if (window.getSelection) {
      var sel = window.getSelection().toString().trim();
      if (sel) return sel;
    }
    return '';
  }

  $(document).on('click', '#opinikoe-ai-optimize-btn', function (e) {
    e.preventDefault();
    var cfg = window.opinikoeSeoEditor || {};

    $('#opinikoe-ai-modal').remove();
    var overlay = $('<div id="opinikoe-ai-modal" style="position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100100;display:flex;align-items:center;justify-content:center;padding:16px;"></div>');
    var modal = $('<div style="background:#fff;border-radius:8px;max-width:780px;width:100%;max-height:88vh;overflow-y:auto;padding:20px;box-shadow:0 12px 32px rgba(0,0,0,.25);"></div>');
    var header = $('<div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e5e7eb;padding-bottom:10px;margin-bottom:14px;"><strong style="font-size:15px;">✨ Rekomendasi Optimasi Artikel (AI SEO + 2026 AIO)</strong><button type="button" id="opinikoe-modal-close" class="button button-small">&times; Tutup</button></div>');
    var out = $('<div></div>');
    modal.append(header, out);
    overlay.append(modal);
    $('body').append(overlay);

    overlay.on('click', function (ev) {
      if (ev.target === overlay[0] || $(ev.target).is('#opinikoe-modal-close')) overlay.remove();
    });

    if (!cfg.aiEnabled) {
      out.html('<div style="color:#b91c1c;">AI belum diaktifkan. Aktifkan di <strong>Opinikoe SEO &gt; 4. Asisten AI &amp; API</strong>.</div>');
      return;
    }

    var data = getEditorData();
    var btn = $(this).prop('disabled', true).text('Menganalisis...');
    out.html('<em>✨ AI sedang menganalisis judul, struktur, dan peluang internal link artikel Anda...</em>');

    $.post(cfg.ajaxUrl, {
      action: 'opinikoe_ai_optimize_post',
      nonce: cfg.aiNonce,
      post_id: cfg.postId || 0,
      title: data.title,
      content: data.content
    }).done(function (res) {
      if (!res || !res.success || !res.data) {
        out.html('<div style="color:#b91c1c;">' + $('<div>').text((res && res.data && res.data.message) || 'Gagal memproses AI.').html() + '</div>');
        return;
      }
      var d = res.data;
      var box = $('<div style="display:grid;gap:12px;"></div>');

      if (Array.isArray(d.seo_titles) && d.seo_titles.length) {
        var tCard = $('<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:12px;"><strong>Pilihan SEO Title (klik untuk pakai):</strong></div>');
        var ulT = $('<ul style="margin:6px 0 0;padding-left:18px;line-height:1.7;"></ul>');
        d.seo_titles.forEach(function (t) {
          var li = $('<li></li>');
          var a = $('<a href="#" style="text-decoration:none;font-weight:600;"></a>').text(t).on('click', function (ev) {
            ev.preventDefault();
            $('#opinikoe_seo_title').val(t).trigger('input');
            $('#opinikoe-snippet-editor').slideDown(120);
            $(this).after(' <span style="color:#16a34a;font-size:11px;">✓ Dipakai</span>');
          });
          li.append(a);
          ulT.append(li);
        });
        tCard.append(ulT);
        box.append(tCard);
      }

      if (d.meta_description) {
        var mdRow = $('<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:12px;"><strong>Meta Description:</strong><div style="font-size:13px;margin:6px 0;"></div></div>');
        mdRow.find('div').text(d.meta_description);
        mdRow.append($('<button type="button" class="button button-primary button-small">Pakai Meta Description</button>').on('click', function () {
          $('#opinikoe_seo_description').val(d.meta_description).trigger('input');
          $('#opinikoe-snippet-editor').slideDown(120);
          $(this).text('✓ Dipakai').prop('disabled', true);
        }));
        box.append(mdRow);
      }

      if (Array.isArray(d.focus_keywords) && d.focus_keywords.length) {
        var kwRow = $('<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:12px;"><strong>Focus Keywords:</strong> <span style="display:block;margin:6px 0;font-size:13px;"></span></div>');
        kwRow.find('span').text(d.focus_keywords.join(', '));
        kwRow.append($('<button type="button" class="button button-primary button-small">Pakai Keywords</button>').on('click', function () {
          $('#opinikoe_focus_keyword').val(d.focus_keywords.slice(0, 5).join(', '));
          renderKeywordPills();
          runAnalysis();
          $(this).text('✓ Dipakai').prop('disabled', true);
        }));
        box.append(kwRow);
      }

      if (d.answer_first) {
        var aioHeading = d.aio_heading || (getEditorData().title ? ('Ringkasan: ' + getEditorData().title) : 'Ringkasan Utama');
        var afWords = d.answer_first.trim().split(/\s+/).filter(Boolean).length;
        var afRow = $('<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:12px;"></div>');
        afRow.append($('<strong></strong>').text('Draft H2 + Answer-First — Fix [AIO 2026] (' + afWords + ' kata):'));
        var afPreview = $('<div style="background:#fff;padding:10px 12px;border-left:3px solid #2271b1;font-size:13px;margin:6px 0;"></div>');
        afPreview.append($('<div style="font-weight:700;font-size:14px;margin-bottom:4px;color:#0f172a;"></div>').text('H2: ' + aioHeading));
        afPreview.append($('<div></div>').text(d.answer_first));
        afRow.append(afPreview);

        var afBtns = $('<div style="display:flex;gap:8px;flex-wrap:wrap;"></div>');
        if (window.wp && wp.data && wp.blocks && wp.data.dispatch('core/block-editor')) {
          afBtns.append($('<button type="button" class="button button-primary button-small">Sisipkan H2 + Jawaban ke Editor</button>').on('click', function () {
            var hBlk = wp.blocks.createBlock('core/heading', { level: 2, content: aioHeading });
            var pBlk = wp.blocks.createBlock('core/paragraph', { content: d.answer_first });
            var existing = wp.data.select('core/block-editor').getBlocks();
            var insertIdx = (existing && existing.length > 0) ? 1 : 0;
            wp.data.dispatch('core/block-editor').insertBlocks([hBlk, pBlk], insertIdx);
            runAnalysis();
            $(this).text('✓ Disisipkan (AIO 2026 Terpenuhi)').prop('disabled', true);
          }));
        }
        afBtns.append($('<button type="button" class="button button-small">Copy Teks</button>').on('click', function () {
          if (navigator.clipboard) navigator.clipboard.writeText(aioHeading + '\n\n' + d.answer_first);
          $(this).text('✓ Disalin');
        }));
        afRow.append(afBtns);
        box.append(afRow);
      }

      if (Array.isArray(d.geo_list) && d.geo_list.length) {
        var glRow = $('<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:12px;"><strong>Poin Ringkasan List — Fix [GEO 2026]:</strong></div>');
        var glUl = $('<ul style="margin:6px 0 8px;padding-left:18px;font-size:13px;line-height:1.55;"></ul>');
        d.geo_list.forEach(function (it) {
          glUl.append($('<li></li>').text(it));
        });
        glRow.append(glUl);
        var glBtns = $('<div style="display:flex;gap:8px;flex-wrap:wrap;"></div>');
        if (window.wp && wp.data && wp.blocks && wp.data.dispatch('core/block-editor')) {
          glBtns.append($('<button type="button" class="button button-primary button-small">Sisipkan List ke Editor</button>').on('click', function () {
            var h3Blk = wp.blocks.createBlock('core/heading', { level: 3, content: 'Poin Penting' });
            var listBlk;
            if (wp.blocks.getBlockType && wp.blocks.getBlockType('core/list-item')) {
              var itemBlks = d.geo_list.map(function (it) {
                return wp.blocks.createBlock('core/list-item', { content: it });
              });
              listBlk = wp.blocks.createBlock('core/list', {}, itemBlks);
            } else {
              var liHtml = d.geo_list.map(function (it) {
                return '<li>' + $('<div>').text(it).html() + '</li>';
              }).join('');
              listBlk = wp.blocks.createBlock('core/list', { values: liHtml });
            }
            wp.data.dispatch('core/block-editor').insertBlocks([h3Blk, listBlk]);
            runAnalysis();
            $(this).text('✓ Disisipkan (GEO 2026 Terpenuhi)').prop('disabled', true);
          }));
        }
        glBtns.append($('<button type="button" class="button button-small">Copy List</button>').on('click', function () {
          if (navigator.clipboard) navigator.clipboard.writeText(d.geo_list.map(function (it) { return '- ' + it; }).join('\n'));
          $(this).text('✓ Disalin');
        }));
        glRow.append(glBtns);
        box.append(glRow);
      }

      if (Array.isArray(d.faqs) && d.faqs.length) {
        var fqRow = $('<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:12px;"><strong>FAQ Schema (otomatis JSON-LD):</strong></div>');
        var fqList = $('<ul style="margin:6px 0 8px;padding-left:18px;font-size:13px;line-height:1.5;"></ul>');
        d.faqs.forEach(function (f) {
          fqList.append($('<li></li>').text((f.question || '') + ' — ' + (f.answer || '')));
        });
        fqRow.append(fqList);
        fqRow.append($('<button type="button" class="button button-primary button-small">Simpan sebagai FAQPage Schema</button>').on('click', function () {
          $('#opinikoe_faq_schema').val(JSON.stringify(d.faqs));
          syncMetaboxMirrors();
          $(this).text('✓ Tersimpan (klik Save/Update)').prop('disabled', true);
        }));
        box.append(fqRow);
      }

      if (Array.isArray(d.internal_links) && d.internal_links.length) {
        function collectParagraphBlocks(blocks, acc) {
          (blocks || []).forEach(function (b) {
            if (b && b.name === 'core/paragraph' && b.attributes && b.attributes.content != null) {
              acc.push(b);
            }
            if (b && Array.isArray(b.innerBlocks) && b.innerBlocks.length) {
              collectParagraphBlocks(b.innerBlocks, acc);
            }
          });
          return acc;
        }

        function escapeReg(str) {
          return String(str).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        }

        function escapeAttr(str) {
          return String(str).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }

        function embedTermInHtml(html, terms, url) {
          var parts = String(html).split(/(<a\b[^>]*>[\s\S]*?<\/a>|<[^>]+>)/i);
          for (var t = 0; t < terms.length; t++) {
            var term = terms[t];
            if (!term || term.length < 3) continue;
            var rx = new RegExp('(^|[\\s.,;:"\'(])(' + escapeReg(term) + ')(?=$|[\\s.,;:!?"\')])', 'i');
            for (var i = 0; i < parts.length; i += 2) {
              var m = rx.exec(parts[i]);
              if (m) {
                var idx = m.index + m[1].length;
                var matched = m[2];
                parts[i] = parts[i].slice(0, idx) + '<a href="' + escapeAttr(url) + '">' + matched + '</a>' + parts[i].slice(idx + matched.length);
                return { replaced: true, html: parts.join(''), matched: matched };
              }
            }
          }
          return { replaced: false };
        }

        function autoEmbedInternalLink(l) {
          if (!window.wp || !wp.data || !wp.data.select('core/block-editor') || !wp.data.dispatch('core/block-editor')) {
            return { ok: false, msg: 'Gutenberg editor tidak aktif.' };
          }
          var url = (l.url && /^https?:\/\//i.test(l.url)) ? l.url : '';
          if (!url) return { ok: false, msg: 'URL tidak valid.' };

          var allBlocks = wp.data.select('core/block-editor').getBlocks();
          var paras = collectParagraphBlocks(allBlocks, []);
          for (var k = 0; k < paras.length; k++) {
            if (String(paras[k].attributes.content).indexOf(url) !== -1) {
              return { ok: true, msg: 'Sudah ada di artikel' };
            }
          }

          var stop = { yang: 1, dan: 1, dari: 1, untuk: 1, saat: 1, atau: 1, pada: 1, dengan: 1, dalam: 1, agar: 1, cara: 1, tips: 1, panduan: 1, adalah: 1, oleh: 1, sebagai: 1, tidak: 1, bisa: 1, akan: 1, juga: 1, lebih: 1, serta: 1, karena: 1, bahwa: 1 };
          var terms = [];
          var rawAnchor = (l.anchor || '').trim();
          if (rawAnchor && !/^(anchor\s*text\s*\d*|teks\s*anchor)$/i.test(rawAnchor)) {
            terms.push(rawAnchor);
          }
          var titleWords = String(l.title || '').toLowerCase().replace(/[^a-z0-9\u00c0-\u024f\s-]/gi, ' ').split(/\s+/).filter(function (w) {
            return w.length >= 4 && !stop[w];
          });
          for (var w = 0; w < titleWords.length - 1; w++) {
            terms.push(titleWords[w] + ' ' + titleWords[w + 1]);
          }
          terms = terms.concat(titleWords);

          // 1. Try matching anchor or title keywords in any paragraph.
          if (terms.length) {
            for (var p = 0; p < paras.length; p++) {
              var resMatch = embedTermInHtml(String(paras[p].attributes.content), terms, url);
              if (resMatch.replaced) {
                wp.data.dispatch('core/block-editor').updateBlockAttributes(paras[p].clientId, { content: resMatch.html });
                runAnalysis();
                return { ok: true, msg: 'Tersemat: "' + resMatch.matched + '"' };
              }
            }
          }

          // 2. Fallback: pick a random paragraph and embed on a suitable random word.
          var eligible = paras.filter(function (b) {
            return stripHtmlSafe(b.attributes.content).length >= 35;
          });
          if (!eligible.length) eligible = paras;
          if (eligible.length) {
            var shuffled = eligible.slice().sort(function () { return Math.random() - 0.5; });
            for (var s = 0; s < shuffled.length; s++) {
              var paraHtml = String(shuffled[s].attributes.content);
              var parts = paraHtml.split(/(<a\b[^>]*>[\s\S]*?<\/a>|<[^>]+>)/i);
              var plainWords = [];
              for (var i = 0; i < parts.length; i += 2) {
                var ws = parts[i].match(/[A-Za-z\u00c0-\u024f]{5,}/g) || [];
                ws.forEach(function (word) {
                  if (!stop[word.toLowerCase()]) plainWords.push(word);
                });
              }
              if (plainWords.length) {
                var chosen = plainWords[Math.floor(Math.random() * plainWords.length)];
                var resRand = embedTermInHtml(paraHtml, [chosen], url);
                if (resRand.replaced) {
                  wp.data.dispatch('core/block-editor').updateBlockAttributes(shuffled[s].clientId, { content: resRand.html });
                  runAnalysis();
                  return { ok: true, msg: 'Tersemat (acak): "' + resRand.matched + '"' };
                }
              }
            }
          }

          // 3. Last resort: append contextual link paragraph if no plain words exist.
          if (wp.blocks && wp.blocks.createBlock) {
            var newBlk = wp.blocks.createBlock('core/paragraph', {
              content: 'Baca juga: <a href="' + escapeAttr(url) + '">' + escapeAttr(l.title || url) + '</a>'
            });
            wp.data.dispatch('core/block-editor').insertBlocks(newBlk);
            runAnalysis();
            return { ok: true, msg: 'Ditambahkan sebagai Baca Juga' };
          }
          return { ok: false, msg: 'Tidak ada paragraf yang bisa disisipi.' };
        }

        var ilRow = $('<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:12px;"></div>');
        var ilHead = $('<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;"><strong>Saran Internal Link:</strong></div>');
        var ilButtons = [];
        var autoAllBtn = $('<button type="button" class="button button-primary button-small">Auto Embed Semua</button>').on('click', function () {
          ilButtons.forEach(function (b) {
            if (!b.prop('disabled')) b.trigger('click');
          });
          $(this).text('✓ Selesai').prop('disabled', true);
        });
        ilHead.append(autoAllBtn);
        ilRow.append(ilHead);

        var ilUl = $('<ul style="margin:8px 0 0;padding-left:18px;font-size:13px;line-height:1.7;"></ul>');
        d.internal_links.forEach(function (l) {
          var li = $('<li style="margin-bottom:6px;"></li>');
          var safeHref = (l.url && /^https?:\/\//i.test(l.url)) ? l.url : '#';
          li.append($('<span></span>').text('Anchor: "' + (l.anchor || '') + '" → '));
          li.append($('<a target="_blank" rel="noopener noreferrer"></a>').attr('href', safeHref).text(l.title || safeHref));
          if (safeHref !== '#' && window.wp && wp.data && wp.data.dispatch('core/block-editor')) {
            var addBtn = $('<button type="button" class="button button-small" style="margin-left:8px;">Auto Embed</button>').on('click', function () {
              var r = autoEmbedInternalLink(l);
              if (r.ok) {
                $(this).text('✓ ' + r.msg).prop('disabled', true);
              } else {
                $(this).text(r.msg);
              }
            });
            ilButtons.push(addBtn);
            li.append(addBtn);
          }
          ilUl.append(li);
        });
        ilRow.append(ilUl);
        box.append(ilRow);
      }

      out.empty().append(box);
    }).fail(function () {
      out.html('<div style="color:#b91c1c;">Gagal menghubungi server WordPress.</div>');
    }).always(function () {
      btn.prop('disabled', false).text('Optimasi Artikel (AI)');
    });
  });

  function openParagraphReviewModal(passedText) {
    var cfg = window.opinikoeSeoEditor || {};
    var para = getSelectedParagraph(passedText);
    var targetBlockId = lastSelectedBlockId;

    $('#opinikoe-ai-modal').remove();
    var overlay = $('<div id="opinikoe-ai-modal" style="position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100100;display:flex;align-items:center;justify-content:center;padding:16px;"></div>');
    var modal = $('<div style="background:#fff;border-radius:8px;max-width:640px;width:100%;max-height:85vh;overflow-y:auto;padding:18px;box-shadow:0 12px 32px rgba(0,0,0,.25);"></div>');
    var header = $('<div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e5e7eb;padding-bottom:10px;margin-bottom:12px;"><strong style="font-size:15px;">✨ Review Paragraf AI (EYD V + Humanizer + SEO)</strong><button type="button" id="opinikoe-modal-close" class="button button-small">&times; Tutup</button></div>');
    var body = $('<div></div>');
    modal.append(header, body);
    overlay.append(modal);
    $('body').append(overlay);

    overlay.on('click', function (ev) {
      if (ev.target === overlay[0] || $(ev.target).is('#opinikoe-modal-close')) overlay.remove();
    });

    if (!cfg.aiEnabled) {
      body.html('<div style="color:#b91c1c;">AI belum diaktifkan. Aktifkan di <strong>Opinikoe SEO &gt; 2. Core SEO &amp; AI</strong>.</div>');
      return;
    }
    if (!para || para.length < 15) {
      body.html('<div style="color:#b91c1c;">Klik blok paragraf (atau sorot teks minimal 15 karakter) di editor terlebih dahulu.</div>');
      return;
    }

    var origPreview = $('<div style="background:#f3f4f6;padding:8px 10px;border-radius:4px;font-size:12px;margin-bottom:12px;"><strong>Paragraf Asli:</strong><div style="margin-top:4px;color:#374151;"></div></div>');
    origPreview.find('div').text(para);
    var statusArea = $('<div><em>✨ AI sedang menganalisis tata bahasa EYD V &amp; menyiapkan 3 variasi...</em></div>');
    body.append(origPreview, statusArea);

    var data = getEditorData();
    var kws = getKeywords();

    $.post(cfg.ajaxUrl, {
      action: 'opinikoe_ai_review_paragraph',
      nonce: cfg.aiNonce,
      paragraph: para,
      title: data.title,
      keyword: kws[0] || ''
    }).done(function (res) {
      if (!res || !res.success || !res.data || !Array.isArray(res.data.variants)) {
        statusArea.html('<div style="color:#b91c1c;">' + $('<div>').text((res && res.data && res.data.message) || 'Gagal mereview paragraf.').html() + '</div>');
        return;
      }
      statusArea.empty();
      var noteText = res.data.grammar_notes || res.data.notes || '';
      if (noteText) {
        statusArea.append($('<p style="margin:0 0 10px;font-size:12px;color:#1e40af;background:#eff6ff;padding:8px;border-radius:4px;"><strong>Koreksi EYD &amp; Humanizer:</strong> <span></span></p>').find('span').text(noteText).end());
      }
      res.data.variants.forEach(function (v) {
        var card = $('<div style="border:1px solid #d1d5db;border-radius:6px;padding:10px;margin-bottom:10px;background:#f9fafb;"></div>');
        card.append($('<strong style="font-size:12px;color:#1d4ed8;"></strong>').text(v.style || 'Variasi'));
        card.append($('<p style="margin:6px 0 8px;font-size:13px;line-height:1.5;color:#111827;"></p>').text(v.text || ''));
        var actions = $('<div style="display:flex;gap:8px;"></div>');
        if (targetBlockId && window.wp && wp.data && wp.data.dispatch('core/block-editor')) {
          actions.append($('<button type="button" class="button button-primary button-small">Replace Paragraf Ini</button>').on('click', function () {
            wp.data.dispatch('core/block-editor').updateBlockAttributes(targetBlockId, { content: v.text });
            overlay.remove();
          }));
        }
        actions.append($('<button type="button" class="button button-small">Copy Teks</button>').on('click', function () {
          if (navigator.clipboard) navigator.clipboard.writeText(v.text || '');
          $(this).text('✓ Disalin');
        }));
        card.append(actions);
        statusArea.append(card);
      });
    }).fail(function () {
      statusArea.html('<div style="color:#b91c1c;">Gagal menghubungi server WordPress.</div>');
    });
  }

  $(document).on('click', '#opinikoe-ai-review-para-btn', function (e) {
    e.preventDefault();
    openParagraphReviewModal();
  });

  // Register Gutenberg Right Sidebar (PluginSidebar) and move SEO panel there cleanly.
  function syncMetaboxMirrors() {
    var mirror = $('#opinikoe-metabox-mirrors');
    var grid = $('#opinikoe-sidebar-mount .opinikoe-seo-grid');
    if (!mirror.length || !grid.length) return;
    mirror.empty();
    grid.find('input[name], select[name], textarea[name]').each(function () {
      var el = $(this);
      var name = el.attr('name');
      if (!name) return;
      if ((el.is(':checkbox') || el.is(':radio')) && !el.is(':checked')) return;
      mirror.append($('<input type="hidden" />').attr('name', name).val(el.val()));
    });
  }

  function mountGridIntoSidebar() {
    var mount = $('#opinikoe-sidebar-mount');
    var grid = $('#opinikoe_seo_metabox .opinikoe-seo-grid');
    if (mount.length && grid.length && !mount.find('.opinikoe-seo-grid').length) {
      if (!$('#opinikoe-metabox-mirrors').length) {
        $('#opinikoe_seo_metabox .inside').append('<div id="opinikoe-metabox-mirrors"></div><p class="description" style="margin:0;">Panel <strong>SEO &amp; AI</strong> aktif di Sidebar Kanan (klik tombol <strong>SEO</strong> di pojok kanan atas).</p>');
      }
      grid.css({ 'grid-template-columns': '1fr', 'gap': '12px' });
      mount.append(grid);
      syncMetaboxMirrors();
    }
  }

  $(document).on('input change', '#opinikoe-sidebar-mount input, #opinikoe-sidebar-mount select, #opinikoe-sidebar-mount textarea', syncMetaboxMirrors);

  if (window.wp && wp.plugins && wp.plugins.registerPlugin && wp.element && (wp.editPost || wp.editor)) {
    var SidebarComp = (wp.editPost && wp.editPost.PluginSidebar) || (wp.editor && wp.editor.PluginSidebar);
    if (SidebarComp) {
      try {
        wp.plugins.registerPlugin('opinikoe-seo', {
          icon: 'chart-line',
          render: function () {
            return wp.element.createElement(
              SidebarComp,
              { name: 'opinikoe-sidebar', title: 'Opinikoe SEO & AI' },
              wp.element.createElement('div', {
                id: 'opinikoe-sidebar-mount',
                style: { padding: '12px' },
                ref: function (el) {
                  if (el) setTimeout(mountGridIntoSidebar, 20);
                }
              })
            );
          }
        });
      } catch (e) {
        // Ignore if already registered.
      }
    }
  }

  // Register "Review AI" button directly on Gutenberg's top Block Toolbar (next to Bold / Italic / Link).
  if (window.wp && wp.hooks && wp.compose && wp.blockEditor && wp.components && wp.element && wp.blockEditor.BlockControls) {
    try {
      var withOpinikoeAiToolbar = wp.compose.createHigherOrderComponent(function (BlockEdit) {
        return function (props) {
          var allowed = ['core/paragraph', 'core/heading', 'core/quote', 'core/list-item', 'core/list'];
          if (!props.isSelected || allowed.indexOf(props.name) === -1) {
            return wp.element.createElement(BlockEdit, props);
          }
          var toolbarBtn = wp.element.createElement(wp.components.ToolbarButton, {
            icon: 'superhero',
            label: '✨ Review AI (EYD V & SEO)',
            onClick: function () {
              var sel = window.getSelection ? String(window.getSelection().toString() || '').trim() : '';
              var raw = (props.attributes && (props.attributes.content || props.attributes.value)) || '';
              var plain = sel.length >= 15 ? sel : stripHtmlSafe(raw);
              openParagraphReviewModal(plain);
            }
          });
          var toolbarControl = wp.components.ToolbarGroup
            ? wp.element.createElement(wp.components.ToolbarGroup, null, toolbarBtn)
            : toolbarBtn;
          return wp.element.createElement(
            wp.element.Fragment,
            null,
            wp.element.createElement(BlockEdit, props),
            wp.element.createElement(
              wp.blockEditor.BlockControls,
              { group: 'inline' },
              toolbarControl
            )
          );
        };
      }, 'withOpinikoeAiToolbar');
      wp.hooks.addFilter('editor.BlockEdit', 'opinikoe-seo/ai-review-toolbar', withOpinikoeAiToolbar);
    } catch (e) {
      // Ignore if editor hooks unavailable.
    }
  }
})(jQuery);
