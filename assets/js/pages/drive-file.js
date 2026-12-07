/* 网盘详情页 · 书斋展卷台 & 同卷选集连播 */
(function (global) {
  'use strict';

  var cfg = global.SY_DRIVE_FILE || null;
  if (!cfg || !cfg.current) return;

  var playlist = Array.isArray(cfg.playlist) && cfg.playlist.length ? cfg.playlist : [cfg.current];
  var currentItem = cfg.current;
  var currentIndex = findIndexById(currentItem.id);
  if (currentIndex < 0) currentIndex = 0;

  var autoplayEnabled = true;
  try {
    autoplayEnabled = localStorage.getItem('sy_drive_autoplay') !== '0';
  } catch (e) {}

  var sidebarOpen = global.innerWidth > 900;
  var countdownTimer = null;
  var countdownLeft = 0;
  var activeFetchSeq = 0;
  var mdViewMode = 'rendered';
  var csvViewMode = 'table';

  function findIndexById(id) {
    for (var i = 0; i < playlist.length; i++) {
      if (Number(playlist[i].id) === Number(id)) return i;
    }
    return -1;
  }

  function el(id) { return document.getElementById(id); }

  function escapeHtml(s) {
    var d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function isDarkMode(mode) {
    return mode === 'image' || mode === 'video';
  }

  function modeIcon(mode) {
    var map = {
      image: 'ph-image',
      video: 'ph-film-strip',
      audio: 'ph-music-notes',
      pdf: 'ph-file-pdf',
      md: 'ph-book-open-text',
      csv: 'ph-table',
      txt: 'ph-scroll',
      office: 'ph-file-doc'
    };
    return map[mode] || 'ph-book-open-text';
  }

  function cancelAutoNext() {
    if (countdownTimer) {
      clearInterval(countdownTimer);
      countdownTimer = null;
    }
    var cd = el('preview-countdown');
    if (cd) cd.classList.add('hidden');
  }
  global.cancelAutoNext = cancelAutoNext;

  function findNextPlayableIndex(fromIdx, mediaOnly) {
    for (var i = fromIdx + 1; i < playlist.length; i++) {
      if (!playlist[i].can_preview) continue;
      if (mediaOnly && playlist[i].mode !== 'audio' && playlist[i].mode !== 'video') continue;
      return i;
    }
    return -1;
  }

  function playNextNow() {
    var mediaOnly = currentItem && (currentItem.mode === 'audio' || currentItem.mode === 'video');
    var nextIdx = findNextPlayableIndex(currentIndex, mediaOnly);
    if (nextIdx < 0 && mediaOnly) nextIdx = findNextPlayableIndex(currentIndex, false);
    cancelAutoNext();
    if (nextIdx >= 0) {
      openAtIndex(nextIdx);
    }
  }
  global.playNextNow = playNextNow;

  function handleMediaEnded() {
    if (!autoplayEnabled) return;
    var nextIdx = findNextPlayableIndex(currentIndex, true);
    if (nextIdx < 0) return;
    cancelAutoNext();
    var nextItem = playlist[nextIdx];
    var cd = el('preview-countdown');
    var txt = el('preview-countdown-text');
    if (!cd || !txt) return;
    countdownLeft = 3;
    txt.textContent = countdownLeft + ' 秒后自动连播：' + nextItem.name;
    cd.classList.remove('hidden');
    countdownTimer = setInterval(function () {
      countdownLeft--;
      if (countdownLeft <= 0) {
        playNextNow();
      } else {
        txt.textContent = countdownLeft + ' 秒后自动连播：' + nextItem.name;
      }
    }, 1000);
  }

  function updatePageShelfHighlight(itemId) {
    document.querySelectorAll('#collection-shelf .collection-ep-card').forEach(function (card) {
      card.classList.toggle('active', Number(card.getAttribute('data-file-id')) === Number(itemId));
    });
  }

  function renderSidebar() {
    var sidebar = el('preview-sidebar');
    var listEl = el('preview-playlist');
    var countEl = el('preview-sidebar-count');
    var autoWrap = el('preview-autoplay-wrap');
    var autoChk = el('preview-autoplay-toggle');
    if (!sidebar || !listEl) return;

    if (playlist.length <= 1) {
      sidebar.classList.add('hidden');
      return;
    }
    sidebar.classList.toggle('hidden', !sidebarOpen);
    if (countEl) countEl.textContent = (currentIndex + 1) + ' / ' + playlist.length;
    if (autoWrap) {
      var hasMedia = playlist.some(function (it) { return it.mode === 'audio' || it.mode === 'video'; });
      autoWrap.style.display = hasMedia ? 'inline-flex' : 'none';
    }
    if (autoChk) {
      autoChk.checked = autoplayEnabled;
      if (!autoChk._bound) {
        autoChk._bound = true;
        autoChk.addEventListener('change', function () {
          autoplayEnabled = !!autoChk.checked;
          try { localStorage.setItem('sy_drive_autoplay', autoplayEnabled ? '1' : '0'); } catch (e) {}
          if (!autoplayEnabled) cancelAutoNext();
        });
      }
    }

    listEl.innerHTML = '';
    playlist.forEach(function (item, idx) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'preview-pl-item' + (idx === currentIndex ? ' is-active' : '');
      var idxStr = (idx + 1 < 10 ? '0' : '') + (idx + 1);
      btn.innerHTML =
        '<span class="pl-idx">' + idxStr + '</span>' +
        '<span class="pl-meta"><span class="pl-name"></span><span class="pl-sub"></span></span>';
      btn.querySelector('.pl-name').textContent = item.name;
      btn.querySelector('.pl-name').title = item.name;
      btn.querySelector('.pl-sub').textContent = item.size_human + (item.can_preview ? '' : ' · 需下载');
      btn.addEventListener('click', function () {
        if (!item.can_preview) {
          location.href = item.page_url;
          return;
        }
        openAtIndex(idx);
      });
      listEl.appendChild(btn);
    });
  }

  function renderToolbar(item, extraBtns) {
    var bar = el('preview-toolbar');
    if (!bar) return;
    var html = '';
    (extraBtns || []).forEach(function (b) {
      if (b.href) {
        html += '<a class="pv-btn' + (b.cls ? ' ' + b.cls : '') + '" href="' + escapeHtml(b.href) + '" target="_blank" rel="noopener" title="' + escapeHtml(b.title || b.label) + '"><i class="ph ' + escapeHtml(b.icon) + '"></i><span class="pv-btn-label">' + escapeHtml(b.label) + '</span></a>';
      } else {
        html += '<button type="button" class="pv-btn' + (b.cls ? ' ' + b.cls : '') + '" id="' + escapeHtml(b.id || '') + '" title="' + escapeHtml(b.title || b.label) + '"><i class="ph ' + escapeHtml(b.icon) + '"></i><span class="pv-btn-label">' + escapeHtml(b.label) + '</span></button>';
      }
    });
    if (playlist.length > 1) {
      html += '<button type="button" class="pv-btn' + (sidebarOpen ? ' is-active' : '') + '" id="pv-toggle-sidebar" title="展开/收起同卷选集"><i class="ph ph-playlist"></i><span class="pv-btn-label">选集 (' + (currentIndex + 1) + '/' + playlist.length + ')</span></button>';
    }
    html += '<a class="pv-btn pv-btn-accent" href="' + escapeHtml(item.dl_url) + '" title="下载文件"><i class="ph ph-download-simple"></i><span class="pv-btn-label">下载</span></a>';
    html += '<button type="button" class="pv-btn pv-btn-close" onclick="closePreview()" title="关闭 (Esc)" aria-label="关闭"><i class="ph ph-x"></i></button>';
    bar.innerHTML = html;

    var sbBtn = el('pv-toggle-sidebar');
    if (sbBtn) {
      sbBtn.addEventListener('click', function () {
        sidebarOpen = !sidebarOpen;
        sbBtn.classList.toggle('is-active', sidebarOpen);
        var sb = el('preview-sidebar');
        if (sb) sb.classList.toggle('hidden', !sidebarOpen);
      });
    }
    (extraBtns || []).forEach(function (b) {
      if (b.id && typeof b.onClick === 'function') {
        var node = el(b.id);
        if (node) node.addEventListener('click', b.onClick);
      }
    });
  }

  function parseLrc(text) {
    var lines = String(text || '').replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');
    var result = [];
    var timeRe = /\[(\d{1,3}):(\d{2})(?:[\.:](\d{1,3}))?\]/g;
    lines.forEach(function (rawLine) {
      var matches = [];
      var m;
      timeRe.lastIndex = 0;
      while ((m = timeRe.exec(rawLine)) !== null) {
        var min = parseInt(m[1], 10);
        var sec = parseInt(m[2], 10);
        var msStr = m[3] || '0';
        var frac = msStr.length === 3 ? parseInt(msStr, 10) / 1000 : (msStr.length === 2 ? parseInt(msStr, 10) / 100 : parseInt(msStr, 10) / 10);
        matches.push(min * 60 + sec + frac);
      }
      if (!matches.length) return;
      var body = rawLine.replace(timeRe, '').trim();
      if (!body) return;
      matches.forEach(function (t) {
        result.push({ time: t, text: body });
      });
    });
    result.sort(function (a, b) { return a.time - b.time; });
    return result;
  }

  function parseCsv(text, delimiter) {
    var rows = [];
    var row = [];
    var field = '';
    var inQuotes = false;
    var s = String(text || '').replace(/^\uFEFF/, '');
    for (var i = 0; i < s.length; i++) {
      var ch = s.charAt(i);
      if (inQuotes) {
        if (ch === '"') {
          if (i + 1 < s.length && s.charAt(i + 1) === '"') {
            field += '"';
            i++;
          } else {
            inQuotes = false;
          }
        } else {
          field += ch;
        }
      } else {
        if (ch === '"') {
          inQuotes = true;
        } else if (ch === delimiter) {
          row.push(field);
          field = '';
        } else if (ch === '\r') {
          if (i + 1 < s.length && s.charAt(i + 1) === '\n') i++;
          row.push(field);
          rows.push(row);
          row = [];
          field = '';
          if (rows.length >= 1000) break;
        } else if (ch === '\n') {
          row.push(field);
          rows.push(row);
          row = [];
          field = '';
          if (rows.length >= 1000) break;
        } else {
          field += ch;
        }
      }
    }
    if (field !== '' || row.length) {
      row.push(field);
      rows.push(row);
    }
    return rows;
  }

  function buildSheetTable(rows, truncated) {
    var wrap = document.createElement('div');
    wrap.className = 'viewer-table-scroll';
    if (!rows || !rows.length) {
      wrap.innerHTML = '<p class="viewer-sheet-note">（表格内容为空）</p>';
      return wrap;
    }
    var maxCols = 0;
    rows.forEach(function (r) { if (r.length > maxCols) maxCols = r.length; });
    var table = document.createElement('table');
    table.className = 'viewer-data-table';
    var thead = document.createElement('thead');
    var htr = document.createElement('tr');
    var idxTh = document.createElement('th');
    idxTh.className = 'viewer-row-idx';
    idxTh.textContent = '#';
    htr.appendChild(idxTh);
    var headRow = rows[0] || [];
    for (var c = 0; c < maxCols; c++) {
      var th = document.createElement('th');
      th.textContent = headRow[c] != null ? String(headRow[c]) : '';
      htr.appendChild(th);
    }
    thead.appendChild(htr);
    table.appendChild(thead);

    var tbody = document.createElement('tbody');
    for (var r = 1; r < rows.length; r++) {
      var tr = document.createElement('tr');
      var rTd = document.createElement('td');
      rTd.className = 'viewer-row-idx';
      rTd.textContent = String(r);
      tr.appendChild(rTd);
      var row = rows[r] || [];
      for (var col = 0; col < maxCols; col++) {
        var td = document.createElement('td');
        td.textContent = row[col] != null ? String(row[col]) : '';
        tr.appendChild(td);
      }
      tbody.appendChild(tr);
    }
    table.appendChild(tbody);
    wrap.appendChild(table);
    if (truncated || rows.length >= 1000) {
      var note = document.createElement('p');
      note.className = 'viewer-sheet-note';
      note.textContent = '仅展示前部分数据行，完整表格请点击右上角「下载」查看。';
      wrap.appendChild(note);
    }
    return wrap;
  }

  function renderFallbackBox(box, title, desc, dlUrl) {
    box.innerHTML =
      '<div class="viewer-fallback-card">' +
      '<i class="ph ph-file-dashed"></i>' +
      '<h4>' + escapeHtml(title) + '</h4>' +
      '<p>' + escapeHtml(desc) + '</p>' +
      '<a class="btn-download" href="' + escapeHtml(dlUrl) + '"><i class="ph ph-download-simple"></i> 取阅下载</a>' +
      '</div>';
  }

  function toggleVideoFullscreen() {
    var wrap = el('viewer-video-wrap');
    var vid = el('viewer-video');
    if (!wrap && !vid) return;
    if (document.fullscreenElement || document.webkitFullscreenElement) {
      if (document.exitFullscreen) document.exitFullscreen();
      else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
      return;
    }
    var target = wrap || vid;
    if (target.requestFullscreen) target.requestFullscreen();
    else if (target.webkitRequestFullscreen) target.webkitRequestFullscreen();
    else if (vid && vid.webkitEnterFullscreen) vid.webkitEnterFullscreen();
  }

  function renderViewer(item) {
    var box = el('viewer-content');
    var seq = ++activeFetchSeq;
    cancelAutoNext();

    if (!item.can_preview) {
      renderToolbar(item, []);
      renderFallbackBox(box, '此格式暂不支持在线展卷', '该文件为归档包或可执行程序，请点击下方按钮下载到本地使用。', item.dl_url);
      return;
    }

    if (item.mode === 'image') {
      renderToolbar(item, [
        {
          id: 'pv-img-zoom',
          icon: 'ph-magnifying-glass-plus',
          label: '1:1 缩放',
          onClick: function () {
            var wrap = el('viewer-image-wrap');
            if (!wrap) return;
            var zoomed = wrap.classList.toggle('is-zoomed');
            var btn = el('pv-img-zoom');
            if (btn) {
              btn.classList.toggle('is-active', zoomed);
              btn.innerHTML = zoomed
                ? '<i class="ph ph-magnifying-glass-minus"></i><span class="pv-btn-label">适应屏幕</span>'
                : '<i class="ph ph-magnifying-glass-plus"></i><span class="pv-btn-label">1:1 缩放</span>';
            }
          }
        }
      ]);
      box.innerHTML = '<div class="viewer-image-wrap" id="viewer-image-wrap"><img class="viewer-img" src="' + escapeHtml(item.url) + '" alt=""></div>';
      var img = box.querySelector('img');
      if (img) {
        img.alt = item.name;
        img.addEventListener('click', function () {
          var zBtn = el('pv-img-zoom');
          if (zBtn) zBtn.click();
        });
      }
      return;
    }

    if (item.mode === 'video') {
      renderToolbar(item, [
        { id: 'pv-video-fs', icon: 'ph-corners-out', label: '影院全屏 (F)', onClick: toggleVideoFullscreen }
      ]);
      box.innerHTML =
        '<div class="viewer-video-wrap" id="viewer-video-wrap">' +
        '<video id="viewer-video" controls autoplay playsinline src="' + escapeHtml(item.url) + '"></video>' +
        '<div class="viewer-media-error hidden" id="viewer-video-error">' +
        '<i class="ph ph-film-strip"></i>' +
        '<p>当前浏览器无法解码此视频格式或编码（如 MKV / HEVC），建议直接下载后使用本地播放器观看。</p>' +
        '<a class="btn-download" href="' + escapeHtml(item.dl_url) + '"><i class="ph ph-download-simple"></i> 取阅下载</a>' +
        '</div></div>';
      var vid = el('viewer-video');
      var errEl = el('viewer-video-error');
      if (vid) {
        vid.addEventListener('error', function () {
          if (errEl) errEl.classList.remove('hidden');
        });
        vid.addEventListener('ended', handleMediaEnded);
      }
      return;
    }

    if (item.mode === 'audio') {
      renderToolbar(item, []);
      var hasPrev = currentIndex > 0;
      var hasNext = findNextPlayableIndex(currentIndex, true) >= 0;
      box.innerHTML =
        '<div class="viewer-audio-stage" id="viewer-audio-stage">' +
        '  <div class="viewer-audio-deck">' +
        '    <div class="vinyl-disc"></div>' +
        '    <h4 class="viewer-audio-title" id="pv-audio-title"></h4>' +
        '    <p class="viewer-audio-sub">' + escapeHtml(item.size_human) + '</p>' +
        '    <audio id="viewer-audio" controls autoplay src="' + escapeHtml(item.url) + '"></audio>' +
        (playlist.length > 1
          ? '<div class="viewer-audio-nav">' +
            '<button type="button" class="pv-btn" id="pv-audio-prev"' + (hasPrev ? '' : ' disabled') + '><i class="ph ph-skip-back"></i> 上一首</button>' +
            '<button type="button" class="pv-btn" id="pv-audio-next"' + (hasNext ? '' : ' disabled') + '><i class="ph ph-skip-forward"></i> 下一首</button>' +
            '</div>'
          : '') +
        '  </div>' +
        '  <div class="viewer-lyrics-pane">' +
        '    <div class="viewer-lyrics-head"><span>歌词赏析</span><span class="viewer-lyrics-source" id="pv-lrc-source">匹配中...</span></div>' +
        '    <div class="viewer-lyrics-scroll" id="pv-lrc-scroll"><div class="viewer-lyrics-empty"><i class="ph ph-music-notes"></i><span>正在检索匹配歌词...</span></div></div>' +
        '  </div>' +
        '</div>';
      var tEl = el('pv-audio-title');
      if (tEl) tEl.textContent = item.name;

      var prevBtn = el('pv-audio-prev');
      if (prevBtn) prevBtn.addEventListener('click', function () {
        for (var i = currentIndex - 1; i >= 0; i--) {
          if (playlist[i].can_preview) { openAtIndex(i); break; }
        }
      });
      var nextBtn = el('pv-audio-next');
      if (nextBtn) nextBtn.addEventListener('click', playNextNow);

      var stage = el('viewer-audio-stage');
      var audio = el('viewer-audio');
      var lrcScroll = el('pv-lrc-scroll');
      var lrcSrcBadge = el('pv-lrc-source');
      var parsedLines = [];
      var activeLrcIdx = -1;

      if (audio && stage) {
        audio.addEventListener('play', function () { stage.classList.add('is-playing'); });
        audio.addEventListener('pause', function () { stage.classList.remove('is-playing'); });
        audio.addEventListener('ended', function () {
          stage.classList.remove('is-playing');
          handleMediaEnded();
        });
        audio.addEventListener('timeupdate', function () {
          if (!parsedLines.length || !lrcScroll) return;
          var now = audio.currentTime + 0.15;
          var idx = -1;
          for (var i = 0; i < parsedLines.length; i++) {
            if (parsedLines[i].time <= now) idx = i;
            else break;
          }
          if (idx !== activeLrcIdx) {
            activeLrcIdx = idx;
            var nodes = lrcScroll.querySelectorAll('.lyric-line');
            nodes.forEach(function (n, k) { n.classList.toggle('is-active', k === idx); });
            if (idx >= 0 && nodes[idx]) {
              var node = nodes[idx];
              var targetTop = node.offsetTop - lrcScroll.clientHeight / 2 + node.clientHeight / 2;
              lrcScroll.scrollTo({ top: Math.max(0, targetTop), behavior: 'smooth' });
            }
          }
        });
      }

      if (item.lyrics_url) {
        fetch(item.lyrics_url, { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (seq !== activeFetchSeq || !lrcScroll) return;
            if (!res || !res.ok || res.source === 'none' || !res.lyrics) {
              if (lrcSrcBadge) lrcSrcBadge.textContent = '纯音乐';
              lrcScroll.innerHTML = '<div class="viewer-lyrics-empty"><i class="ph ph-vinyl-record"></i><span>纯音乐 / 暂无歌词，请静心聆听</span></div>';
              return;
            }
            if (lrcSrcBadge) {
              lrcSrcBadge.textContent = res.source === 'local' ? ('本地歌词 · ' + (res.lrc_name || '.lrc')) : '在线歌词 · lrclib';
            }
            if (res.synced) {
              parsedLines = parseLrc(res.lyrics);
              if (parsedLines.length) {
                lrcScroll.innerHTML = '';
                parsedLines.forEach(function (line) {
                  var div = document.createElement('div');
                  div.className = 'lyric-line is-timed';
                  div.textContent = line.text;
                  div.addEventListener('click', function () {
                    if (audio) {
                      audio.currentTime = line.time;
                      if (audio.paused) audio.play().catch(function () {});
                    }
                  });
                  lrcScroll.appendChild(div);
                });
                return;
              }
            }
            lrcScroll.innerHTML = '';
            String(res.lyrics).split(/\r?\n/).forEach(function (ln) {
              var div = document.createElement('div');
              div.className = 'lyric-line';
              div.textContent = ln || ' ';
              lrcScroll.appendChild(div);
            });
          })
          .catch(function () {
            if (seq !== activeFetchSeq || !lrcScroll) return;
            if (lrcSrcBadge) lrcSrcBadge.textContent = '暂无歌词';
            lrcScroll.innerHTML = '<div class="viewer-lyrics-empty"><i class="ph ph-vinyl-record"></i><span>纯音乐 / 暂无歌词，请静心聆听</span></div>';
          });
      }
      return;
    }

    if (item.mode === 'pdf') {
      renderToolbar(item, [
        { href: item.url, icon: 'ph-arrow-square-out', label: '新标签页打开' }
      ]);
      box.innerHTML = '<iframe class="viewer-frame" title="PDF 预览" src="' + escapeHtml(item.url) + '"></iframe>';
      return;
    }

    if (item.mode === 'md') {
      mdViewMode = 'rendered';
      var cachedMd = null;
      var updateMdView = function () {
        if (!cachedMd) return;
        var toggleBtn = el('pv-md-toggle');
        if (toggleBtn) {
          toggleBtn.classList.toggle('is-active', mdViewMode === 'raw');
          toggleBtn.innerHTML = mdViewMode === 'raw'
            ? '<i class="ph ph-book-open-text"></i><span class="pv-btn-label">渲染预览</span>'
            : '<i class="ph ph-code"></i><span class="pv-btn-label">源码视图</span>';
        }
        if (mdViewMode === 'raw') {
          box.innerHTML = '<div class="viewer-scroll-pane"><pre class="viewer-text" id="pv-md-raw"></pre></div>';
          el('pv-md-raw').textContent = cachedMd.raw;
        } else {
          box.innerHTML = '<div class="viewer-scroll-pane"><article class="viewer-md-rendered article-body">' + cachedMd.html + '</article></div>';
        }
      };
      renderToolbar(item, [
        {
          id: 'pv-md-toggle',
          icon: 'ph-code',
          label: '源码视图',
          onClick: function () {
            mdViewMode = mdViewMode === 'rendered' ? 'raw' : 'rendered';
            updateMdView();
          }
        }
      ]);
      box.innerHTML = '<div class="viewer-scroll-pane"><pre class="viewer-text">正在展卷载入...</pre></div>';
      fetch(item.preview_url, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (seq !== activeFetchSeq) return;
          if (!res || !res.ok) {
            renderFallbackBox(box, '无法在线展开 Markdown', (res && res.msg) || '文件较大或读取失败，请直接下载查看。', item.dl_url);
            return;
          }
          cachedMd = res;
          updateMdView();
        })
        .catch(function () {
          if (seq !== activeFetchSeq) return;
          renderFallbackBox(box, '在线预览加载失败', '网络波动或存储访问异常，请点击下方按钮下载查看。', item.dl_url);
        });
      return;
    }

    if (item.mode === 'csv') {
      csvViewMode = 'table';
      var rawCsv = '';
      var parsedCsv = [];
      var updateCsvView = function () {
        var btn = el('pv-csv-toggle');
        if (btn) {
          btn.classList.toggle('is-active', csvViewMode === 'raw');
          btn.innerHTML = csvViewMode === 'raw'
            ? '<i class="ph ph-table"></i><span class="pv-btn-label">表格视图</span>'
            : '<i class="ph ph-code"></i><span class="pv-btn-label">源码视图</span>';
        }
        if (csvViewMode === 'raw') {
          box.innerHTML = '<div class="viewer-scroll-pane"><pre class="viewer-text" id="pv-csv-raw"></pre></div>';
          el('pv-csv-raw').textContent = rawCsv;
        } else {
          box.innerHTML = '<div class="viewer-sheet-wrap" id="pv-csv-wrap"></div>';
          el('pv-csv-wrap').appendChild(buildSheetTable(parsedCsv, false));
        }
      };
      renderToolbar(item, [
        {
          id: 'pv-csv-toggle',
          icon: 'ph-code',
          label: '源码视图',
          onClick: function () {
            csvViewMode = csvViewMode === 'table' ? 'raw' : 'table';
            updateCsvView();
          }
        }
      ]);
      box.innerHTML = '<div class="viewer-scroll-pane"><pre class="viewer-text">正在解析表格...</pre></div>';
      fetch(item.proxy_url, { credentials: 'same-origin' })
        .then(function (r) {
          if (!r.ok) return r.text().then(function (t) { throw new Error(t || ('HTTP ' + r.status)); });
          return r.text();
        })
        .then(function (t) {
          if (seq !== activeFetchSeq) return;
          rawCsv = t;
          parsedCsv = parseCsv(t, item.ext === 'tsv' ? '\t' : ',');
          updateCsvView();
        })
        .catch(function (err) {
          if (seq !== activeFetchSeq) return;
          renderFallbackBox(box, '无法在线解析表格', (err && err.message) || '请直接下载查看。', item.dl_url);
        });
      return;
    }

    if (item.mode === 'txt') {
      renderToolbar(item, []);
      box.innerHTML = '<div class="viewer-scroll-pane"><pre class="viewer-text" id="pv-txt-pre">正在展卷载入...</pre></div>';
      fetch(item.proxy_url, { credentials: 'same-origin' })
        .then(function (r) {
          if (!r.ok) return r.text().then(function (t) { throw new Error(t || ('HTTP ' + r.status)); });
          return r.text();
        })
        .then(function (t) {
          if (seq !== activeFetchSeq) return;
          var pre = el('pv-txt-pre');
          if (pre) pre.textContent = t;
        })
        .catch(function (err) {
          if (seq !== activeFetchSeq) return;
          renderFallbackBox(box, '文本在线阅读受限', (err && err.message) || '在线预览加载失败，请直接下载查看。', item.dl_url);
        });
      return;
    }

    if (item.mode === 'office') {
      var loadLocalOffice = function () {
        if (item.ext !== 'docx' && item.ext !== 'xlsx') {
          renderFallbackBox(box, '暂不支持在线解析此文档', '该文档属于私密/本机存储或旧版二进制格式，为保障隐私不外发至第三方预览服务，请下载后本地查看。', item.dl_url);
          return;
        }
        box.innerHTML = '<div class="viewer-scroll-pane"><pre class="viewer-text">正在安全解析文档内容...</pre></div>';
        fetch(item.preview_url, { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (seq !== activeFetchSeq) return;
            if (!res || !res.ok) {
              renderFallbackBox(box, '无法本地解析此文档', (res && res.msg) || '请点击下方按钮下载查看。', item.dl_url);
              return;
            }
            if (res.type === 'docx') {
              box.innerHTML = '<div class="viewer-scroll-pane"><article class="viewer-md-rendered article-body">' + res.html + '</article></div>';
              return;
            }
            if (res.type === 'xlsx') {
              var sheets = Array.isArray(res.sheets) ? res.sheets : [];
              if (!sheets.length) {
                renderFallbackBox(box, '工作簿为空', '未读取到工作表内容，请下载查看。', item.dl_url);
                return;
              }
              var activeSheet = 0;
              var renderXlsxSheet = function (idx) {
                activeSheet = idx;
                box.innerHTML = '<div class="viewer-sheet-wrap" id="pv-xlsx-wrap"></div>';
                var wrap = el('pv-xlsx-wrap');
                if (sheets.length > 1) {
                  var tabs = document.createElement('div');
                  tabs.className = 'viewer-sheet-tabs';
                  sheets.forEach(function (sh, si) {
                    var tb = document.createElement('button');
                    tb.type = 'button';
                    tb.className = 'viewer-sheet-tab' + (si === activeSheet ? ' is-active' : '');
                    tb.textContent = sh.name || ('Sheet' + (si + 1));
                    tb.addEventListener('click', function () { renderXlsxSheet(si); });
                    tabs.appendChild(tb);
                  });
                  wrap.appendChild(tabs);
                }
                wrap.appendChild(buildSheetTable(sheets[activeSheet].rows || [], !!sheets[activeSheet].truncated));
              };
              renderXlsxSheet(0);
            }
          })
          .catch(function () {
            if (seq !== activeFetchSeq) return;
            renderFallbackBox(box, '文档解析失败', '请点击下方按钮下载后使用本地办公软件查看。', item.dl_url);
          });
      };

      if (item.office_url) {
        var extra = [{ href: item.office_url, icon: 'ph-arrow-square-out', label: '新窗口预览' }];
        if (item.ext === 'docx' || item.ext === 'xlsx') {
          extra.push({ id: 'pv-office-local', icon: 'ph-file-text', label: '本地解析', onClick: loadLocalOffice });
        }
        renderToolbar(item, extra);
        box.innerHTML = '<iframe class="viewer-frame" title="Office Online 预览" src="' + escapeHtml(item.office_url) + '"></iframe>';
      } else {
        renderToolbar(item, []);
        loadLocalOffice();
      }
    }
  }

  function openAtIndex(idx) {
    if (idx < 0 || idx >= playlist.length) return;
    currentIndex = idx;
    currentItem = playlist[idx];

    var container = el('preview-container');
    var titleEl = el('preview-title');
    var iconEl = el('preview-mode-icon');
    var epBadge = el('preview-ep-badge');

    if (container) {
      container.classList.toggle('mode-dark', isDarkMode(currentItem.mode));
      container.classList.toggle('mode-paper', !isDarkMode(currentItem.mode));
    }
    if (titleEl) titleEl.textContent = currentItem.name;
    if (iconEl) iconEl.className = 'ph ' + modeIcon(currentItem.mode) + ' preview-title-icon';
    if (epBadge) {
      if (playlist.length > 1) {
        epBadge.textContent = '第 ' + (idx + 1) + ' / ' + playlist.length + ' 卷';
        epBadge.classList.remove('hidden');
      } else {
        epBadge.classList.add('hidden');
      }
    }

    updatePageShelfHighlight(currentItem.id);
    renderSidebar();
    renderViewer(currentItem);

    el('preview-modal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
  }

  global.previewFile = function () {
    openAtIndex(currentIndex);
  };

  global.selectCollectionItem = function (ev, fileId) {
    if (ev && (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey || ev.button === 1)) {
      return true;
    }
    var idx = findIndexById(fileId);
    if (idx < 0) return true;
    var item = playlist[idx];
    if (!item.can_preview) return true;
    if (ev) ev.preventDefault();
    openAtIndex(idx);
    return false;
  };

  global.closePreview = function () {
    cancelAutoNext();
    activeFetchSeq++;
    if (document.fullscreenElement || document.webkitFullscreenElement) {
      if (document.exitFullscreen) document.exitFullscreen().catch(function () {});
      else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
    }
    var modal = el('preview-modal');
    if (modal) modal.classList.add('hidden');
    var box = el('viewer-content');
    if (box) {
      box.querySelectorAll('video, audio').forEach(function (m) {
        try { m.pause(); m.removeAttribute('src'); m.load(); } catch (e) {}
      });
      box.innerHTML = '';
    }
    document.body.style.overflow = '';
  };

  global.shareFile = function () {
    var u = location.href.split('#')[0];
    if (navigator.share) { navigator.share({ title: document.title, url: u }).catch(function () {}); return; }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(u).then(function () {
        showToast('链接已复制');
      }, function () {
        syPrompt({ title: '分享文件链接', msg: '请复制下面的链接：', value: u, okText: '完成' });
      });
      return;
    }
    syPrompt({ title: '分享文件链接', msg: '请复制下面的链接：', value: u, okText: '完成' });
  };

  document.addEventListener('keydown', function (e) {
    var modal = el('preview-modal');
    if (!modal || modal.classList.contains('hidden')) return;
    if (e.key === 'Escape') {
      global.closePreview();
      return;
    }
    var tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
    if (tag === 'input' || tag === 'textarea' || (e.target && e.target.isContentEditable)) return;
    if ((e.key === 'f' || e.key === 'F') && currentItem && currentItem.mode === 'video') {
      e.preventDefault();
      toggleVideoFullscreen();
    }
  });
})(window);
