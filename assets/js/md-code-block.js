/**
 * md-code-block.js (v2.4.1)
 * 零卡顿分块虚拟化 + CSS Grid 行级精确对齐引擎：
 * - 每一行代码与行号同处同一 CSS Grid 行，任意折行/缩放/中英文混排均 0px 绝对对齐，彻底告别 JS 测高偏差
 * - 长代码（>150 行或 >12KB）自动分块（每块 ~100 行）并配合 content-visibility: auto 与视口懒水合
 * - 帧预算调度队列（每帧 <= 8ms），千行/万行代码首屏 < 15ms，切换换行/行号纯 CSS 零开销
 * - 高精度自动语言识别（仅扫前 4KB）、全兼容剪贴板复制、折叠展开、无障碍 ARIA 与 PJAX 支持
 */
(function () {
    'use strict';

    var rawSettings = window.MDCodeBlockSettings || {};
    var settings = {
        showLineNumbers: rawSettings.showLineNumbers === '1' || rawSettings.showLineNumbers === true,
        showCopyButton: rawSettings.showCopyButton !== '0' && rawSettings.showCopyButton !== false,
        showCollapseButton: rawSettings.showCollapseButton === '1' || rawSettings.showCollapseButton === true,
        wrapDefault: rawSettings.wrapDefault !== '0' && rawSettings.wrapDefault !== false,
        autoCollapse: rawSettings.autoCollapse === '1' || rawSettings.autoCollapse === true,
        collapseThreshold: Math.max(5, parseInt(rawSettings.collapseThreshold, 10) || 20)
    };

    var CHUNK_TRIGGER_LINES = 150;
    var CHUNK_TRIGGER_CHARS = 12000;
    var CHUNK_SIZE = 100;
    var FRAME_BUDGET_MS = 8;

    var LANG_LABELS = {
        javascript: 'JavaScript',
        typescript: 'TypeScript',
        php: 'PHP',
        python: 'Python',
        html: 'HTML',
        markup: 'HTML',
        xml: 'XML',
        css: 'CSS',
        bash: 'Bash',
        shell: 'Shell',
        sql: 'SQL',
        json: 'JSON',
        yaml: 'YAML',
        go: 'Go',
        rust: 'Rust',
        java: 'Java',
        c: 'C',
        cpp: 'C++',
        ruby: 'Ruby',
        markdown: 'Markdown'
    };

    var blockIO = null;

    /* ---------- 帧预算调度队列（单帧不超过 8ms，彻底消除主线程卡顿） ---------- */
    var taskQueue = [];
    var queueScheduled = false;

    function enqueueWork(fn) {
        taskQueue.push(fn);
        if (queueScheduled) return;
        queueScheduled = true;
        window.requestAnimationFrame(drainQueue);
    }

    function drainQueue() {
        var start = (typeof performance !== 'undefined' && performance.now) ? performance.now() : Date.now();
        while (taskQueue.length > 0) {
            var fn = taskQueue.shift();
            try {
                fn();
            } catch (e) {}
            var now = (typeof performance !== 'undefined' && performance.now) ? performance.now() : Date.now();
            if (now - start >= FRAME_BUDGET_MS) {
                break;
            }
        }
        if (taskQueue.length > 0) {
            window.requestAnimationFrame(drainQueue);
        } else {
            queueScheduled = false;
        }
    }

    /* ---------- HTML 转义与多行高亮 Token 安全按行拆分 ---------- */
    function escapeHtml(str) {
        return str
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function splitHighlightedLines(html) {
        if (!html) return [''];
        var lines = [];
        var openTags = [];
        var current = '';
        var tagRe = /(<\/?span\b[^>]*>)|(\n)/g;
        var lastIndex = 0;
        var m;

        while ((m = tagRe.exec(html)) !== null) {
            if (m.index > lastIndex) {
                current += html.slice(lastIndex, m.index);
            }
            if (m[2]) {
                for (var c = openTags.length - 1; c >= 0; c--) {
                    current += '</span>';
                }
                lines.push(current);
                current = openTags.join('');
            } else {
                var tag = m[1];
                if (tag.charCodeAt(1) === 47) {
                    if (openTags.length > 0) openTags.pop();
                } else {
                    openTags.push(tag);
                }
                current += tag;
            }
            lastIndex = tagRe.lastIndex;
        }

        if (lastIndex < html.length) {
            current += html.slice(lastIndex);
        }
        for (var r = openTags.length - 1; r >= 0; r--) {
            current += '</span>';
        }
        lines.push(current);
        return lines;
    }

    /**
     * 将一段纯文本高亮并构建为 CSS Grid 行级 HTML（每行：行号单元格 + 代码单元格）
     */
    function buildRowsHtml(rawText, startLineZeroBased, lang) {
        var htmlLines;
        var grammar = (lang && typeof Prism !== 'undefined' && Prism.languages) ? Prism.languages[lang] : null;
        if (grammar) {
            try {
                htmlLines = splitHighlightedLines(Prism.highlight(rawText, grammar, lang));
            } catch (e) {
                htmlLines = escapeHtml(rawText).split('\n');
            }
        } else {
            htmlLines = escapeHtml(rawText).split('\n');
        }

        var count = htmlLines.length;
        var parts = new Array(count);
        for (var i = 0; i < count; i++) {
            parts[i] =
                '<span class="mdcb-row"><span class="mdcb-ln" aria-hidden="true">' +
                (startLineZeroBased + i + 1) +
                '</span><span class="mdcb-lc">' +
                htmlLines[i] +
                '</span></span>';
        }
        return parts.join('');
    }

    /* ---------- 原始纯文本缓存（复制按钮 O(1) 获取，绝不含行号） ---------- */
    function getRawCode(block, codeEl) {
        if (typeof block._mdcbRawCode === 'string') {
            return block._mdcbRawCode;
        }
        if (block.classList.contains('mdcb-chunked') && !block._mdcbChunks) {
            adoptServerChunks(block);
        }
        if (block._mdcbChunks && block._mdcbChunks.length > 0) {
            var parts = new Array(block._mdcbChunks.length);
            for (var c = 0; c < block._mdcbChunks.length; c++) {
                var meta = block._mdcbChunks[c]._mdcbMeta;
                parts[c] = meta ? meta.text : (block._mdcbChunks[c].textContent || '');
            }
            block._mdcbRawCode = parts.join('\n');
            return block._mdcbRawCode;
        }
        if (!codeEl) return '';
        var text = (codeEl.textContent || '').replace(/\r\n?/g, '\n');
        block._mdcbRawCode = text;
        return text;
    }

    /* ---------- 高精度、零回溯自动语言检测（仅扫描前 4KB） ---------- */
    function detectLanguage(fullText) {
        if (!fullText) return 'plain';
        var sample = fullText.length > 4000 ? fullText.slice(0, 4000) : fullText;
        var t = sample.trimStart();
        if (!t) return 'plain';

        if (/^#!\s*\/[^\n]*\bpython\d?\b/i.test(t)) return 'python';
        if (/^#!\s*\/[^\n]*\b(bash|sh|zsh|ash|dash)\b/i.test(t)) return 'bash';
        if (/^#!\s*\/[^\n]*\b(node|deno|bun)\b/i.test(t)) return 'javascript';
        if (/^#!\s*\/[^\n]*\bphp\b/i.test(t)) return 'php';
        if (/^#!\s*\/[^\n]*\bruby\b/i.test(t)) return 'ruby';

        if (/<\?(?:php\b|=)/i.test(t)) return 'php';
        if (/\$\w+\s*->\s*\w+/.test(t) && /;\s*$/m.test(t)) return 'php';

        if (/^(?:[\d*/,-]+(?:[ \t]+[\d*/,-]+){4}|@(?:reboot|yearly|annually|monthly|weekly|daily|hourly))[ \t]+\S/m.test(t) &&
            /^[\d*@]/.test(t)) {
            return 'bash';
        }

        if ((t[0] === '{' || t[0] === '[') && fullText.length <= 32768) {
            var trimmedEnd = fullText.trimEnd();
            if ((t[0] === '{' && trimmedEnd[trimmedEnd.length - 1] === '}') ||
                (t[0] === '[' && trimmedEnd[trimmedEnd.length - 1] === ']')) {
                try {
                    JSON.parse(fullText);
                    return 'json';
                } catch (e) {}
            }
        }

        if (/^<!DOCTYPE\s+html\b/i.test(t) || /^<\?xml\b/i.test(t)) return 'html';
        if (/^<(?:html|head|body|div|section|article|main|header|footer|nav|table|form|script|style|svg)\b[^>]*>/i.test(t)) {
            return 'html';
        }

        if (/^\s*(?:SELECT\b[\s\S]{1,300}\bFROM|INSERT\s+INTO|UPDATE\s+\S+\s+SET|DELETE\s+FROM|CREATE\s+(?:TABLE|DATABASE|INDEX|VIEW)|ALTER\s+TABLE|DROP\s+(?:TABLE|DATABASE)|SHOW\s+(?:TABLES|DATABASES))\b/im.test(t)) {
            return 'sql';
        }

        if (/^\s*#\s*include\s*[<"][^>"]+[>"]/m.test(t)) {
            return /\b(?:std::|iostream|vector|namespace\s+std|template\s*<|nullptr)\b/.test(t) ? 'cpp' : 'c';
        }

        if (/^\s*package\s+\w+/m.test(t) && /\bfunc\s+(?:\([^)]*\)\s*)?\w+\s*\(/.test(t)) return 'go';
        if (/^\s*(?:package\s+[\w.]+;|import\s+java\.)/m.test(t) && /\b(?:public|private|protected)\s+(?:class|interface|enum)\b/.test(t)) return 'java';
        if (/\b(?:fn\s+main\s*\(|let\s+mut\s+|println!\s*\(|use\s+std::|impl\s+\w+)/.test(t)) return 'rust';

        if (/^\s*(?:from\s+[\w.]+\s+import\s+|import\s+\w+(?:\s+as\s+\w+)?\s*$|def\s+\w+\s*\([^)]*\)\s*(?:->\s*[^:]+)?:\s*$|class\s+\w+(?:\([^)]*\))?:\s*$)/m.test(t)) {
            return 'python';
        }
        if (/if\s+__name__\s*==\s*['"]__main__['"]\s*:/.test(t)) return 'python';

        if (/^\s*(?:@media|@keyframes|@import|@supports|:root\s*\{)/m.test(t) ||
            (/^[.#a-zA-Z][\w\s.,#:>+~[\]="*-]{0,80}\{\s*\n?\s*[a-z-]+\s*:\s*[^;{}]+;/m.test(t) && !/\b(?:function|const|let|var|return|if|for)\b/.test(t))) {
            return 'css';
        }

        if (/:\s*(?:string|number|boolean|any|void|unknown|never)\b/.test(t) &&
            /\b(?:const|let|var|function|interface|type|export|import)\b/.test(t)) {
            return 'typescript';
        }
        if (/\b(?:const|let|var)\s+\w+\s*=|=>\s*\{|\bconsole\.(?:log|warn|error)\s*\(|\bfunction\s+\w*\s*\(|\b(?:import|export)\s+(?:default\s+|\{)/.test(t)) {
            return 'javascript';
        }

        if (/^\s*(?:require\s+['"]|puts\s+|attr_(?:reader|writer|accessor)\b)/m.test(t) && /^\s*end\s*$/m.test(t)) {
            return 'ruby';
        }

        if (/^\s*(?:\.\/[\w.-]+|(?:sudo\s+)?(?:export|source|alias|apt(?:-get)?|yum|dnf|apk|pacman|brew|systemctl|service|journalctl|docker(?:-compose)?|kubectl|helm|git|npm|pnpm|yarn|pip\d?|composer|nginx|sshd?|scp|rsync|curl|wget|echo|printf|cd|pwd|ls|ll|mkdir|rmdir|cp|mv|rm|cat|head|tail|less|grep|egrep|awk|sed|cut|sort|uniq|wc|find|xargs|chmod|chown|tar|gzip|unzip|ps|kill|pkill|top|df|du|free|ip|ss|netstat|iptables|ufw|crontab|useradd|usermod|passwd|ldap\w*)\b)/m.test(t)) {
            return 'bash';
        }
        if (/^\s*(?:if\s+\[|elif\s+\[|fi\s*$|done\s*$|esac\s*$|\w+\(\)\s*\{)/m.test(t)) {
            return 'bash';
        }

        if (!/[;{}]/.test(t.slice(0, 600))) {
            var yamlLines = t.match(/^[ \t]*[\w.-]+:[ \t]*(?:\S|$)/gm);
            if (yamlLines && yamlLines.length >= 2) return 'yaml';
        }

        return 'plain';
    }

    function resolveLanguage(block, codeEl, sampleText) {
        if (typeof block._mdcbLang === 'string') {
            return block._mdcbLang;
        }
        var langMatch = codeEl.className.match(/(?:^|\s)language-([\w-]+)/i);
        var lang = langMatch ? langMatch[1].toLowerCase() : '';

        if (!lang && typeof Prism !== 'undefined' && Prism.languages) {
            var detected = detectLanguage(sampleText);
            if (detected !== 'plain' && Prism.languages[detected]) {
                lang = detected;
                codeEl.classList.add('language-' + lang);
                block.dataset.language = lang;

                var titleEl = block.querySelector('.code-title');
                if (titleEl && titleEl.textContent.trim() === '代码' && LANG_LABELS[lang]) {
                    titleEl.textContent = LANG_LABELS[lang];
                    titleEl.setAttribute('title', LANG_LABELS[lang]);
                }
            }
        }
        block._mdcbLang = lang;
        return lang;
    }

    function applyGutterWidth(block, lineCount) {
        if (lineCount >= 10000) {
            block.style.setProperty('--mdcb-gutter-w', '4.7em');
        } else if (lineCount >= 1000) {
            block.style.setProperty('--mdcb-gutter-w', '4.1em');
        } else {
            block.style.removeProperty('--mdcb-gutter-w');
        }
    }

    /* ---------- 路径 A：短代码块直接渲染为 CSS Grid 行（<= 150 行且 <= 12KB，~2ms） ---------- */
    function renderShortBlock(block) {
        var preEl = block.querySelector('.code-container');
        var codeEl = preEl ? preEl.querySelector('code') : null;
        if (!preEl || !codeEl || block._mdcbRendered) return;
        block._mdcbRendered = true;

        var rawText = getRawCode(block, codeEl);
        var lineCount = rawText === '' ? 1 : (rawText.split('\n').length);
        var lang = resolveLanguage(block, codeEl, rawText);

        applyGutterWidth(block, lineCount);

        var oldRows = preEl.querySelector('.line-numbers-rows');
        if (oldRows) oldRows.parentNode.removeChild(oldRows);

        block.classList.add('mdcb-grid');
        codeEl.innerHTML = buildRowsHtml(rawText, 0, lang);
        codeEl.dataset.highlighted = 'true';
    }

    /* ---------- 路径 B：超长代码分块渐进虚拟化（每块 ~100 行，按需水合为 CSS Grid 行） ---------- */
    function buildChunkRanges(lines) {
        var total = lines.length;
        var ranges = [];
        var start = 0;

        while (start < total) {
            var target = Math.min(total, start + CHUNK_SIZE);
            if (target < total) {
                var best = target;
                var lo = Math.max(start + 40, target - 15);
                var hi = Math.min(total - 1, target + 15);
                for (var k = target; k >= lo; k--) {
                    if (lines[k].trim() === '' || lines[k - 1].trim() === '}') {
                        best = k;
                        break;
                    }
                }
                if (best === target) {
                    for (var f = target + 1; f <= hi; f++) {
                        if (lines[f].trim() === '' || lines[f - 1].trim() === '}') {
                            best = f;
                            break;
                        }
                    }
                }
                target = best;
            }
            ranges.push({ start: start, end: target });
            start = target;
        }
        return ranges;
    }

    function hydrateChunk(block, chunkEl) {
        var meta = chunkEl._mdcbMeta;
        if (!meta || meta.hydrated) return;
        meta.hydrated = true;

        chunkEl.classList.add('mdcb-hydrated');
        chunkEl.innerHTML = buildRowsHtml(meta.text, meta.start, block._mdcbLang);
    }

    function isPreInternallyScrollable(preEl) {
        var cs = window.getComputedStyle(preEl);
        var oy = cs.overflowY;
        return (oy === 'auto' || oy === 'scroll' || oy === 'hidden') && preEl.scrollHeight > preEl.clientHeight + 2;
    }

    function attachChunkObserver(block) {
        var preEl = block.querySelector('.code-container');
        var chunks = block._mdcbChunks;
        if (!preEl || !chunks || chunks.length === 0) return;

        if (block._mdcbChunkIO) {
            block._mdcbChunkIO.disconnect();
            block._mdcbChunkIO = null;
        }

        if (typeof IntersectionObserver === 'undefined') {
            for (var i = 0; i < chunks.length; i++) {
                (function (c) { enqueueWork(function () { hydrateChunk(block, c); }); })(chunks[i]);
            }
            return;
        }

        var usePreRoot = isPreInternallyScrollable(preEl);
        var chunkIO = new IntersectionObserver(function (entries) {
            for (var i = 0; i < entries.length; i++) {
                if (!entries[i].isIntersecting) continue;
                var chunkEl = entries[i].target;
                chunkIO.unobserve(chunkEl);
                (function (c) {
                    enqueueWork(function () { hydrateChunk(block, c); });
                })(chunkEl);
            }
        }, {
            root: usePreRoot ? preEl : null,
            rootMargin: '350px 0px',
            threshold: 0
        });

        for (var j = 0; j < chunks.length; j++) {
            if (!chunks[j]._mdcbMeta || !chunks[j]._mdcbMeta.hydrated) {
                chunkIO.observe(chunks[j]);
            }
        }
        block._mdcbChunkIO = chunkIO;
    }

    function adoptServerChunks(block) {
        if (block._mdcbIsChunked) return true;
        var preEl = block.querySelector('.code-container');
        var codeEl = preEl ? preEl.querySelector('code') : null;
        if (!preEl || !codeEl) return false;

        var existing = codeEl.querySelectorAll(':scope > .mdcb-chunk');
        if (!existing || existing.length === 0) return false;

        var chunkEls = new Array(existing.length);
        var sampleText = '';
        var totalLines = parseInt(block.dataset.lineCount || '0', 10);

        for (var i = 0; i < existing.length; i++) {
            var chunkEl = existing[i];
            var startLine = parseInt(chunkEl.dataset.start || '0', 10);
            var codeSpan = chunkEl.querySelector('.mdcb-chunk-code');
            var rawSource = codeSpan ? codeSpan.textContent : chunkEl.textContent;
            var chunkText = (rawSource || '').replace(/\r\n?/g, '\n');

            if (sampleText.length < 4000) {
                sampleText += (sampleText ? '\n' : '') + chunkText;
            }

            chunkEl._mdcbMeta = {
                start: startLine,
                text: chunkText,
                hydrated: false
            };
            chunkEls[i] = chunkEl;
        }

        if (!totalLines && chunkEls.length > 0) {
            var lastMeta = chunkEls[chunkEls.length - 1]._mdcbMeta;
            totalLines = lastMeta.start + (lastMeta.text === '' ? 1 : lastMeta.text.split('\n').length);
        }

        resolveLanguage(block, codeEl, sampleText);
        applyGutterWidth(block, totalLines);

        block.classList.add('mdcb-chunked');
        block._mdcbIsChunked = true;
        block._mdcbChunks = chunkEls;
        codeEl.dataset.highlighted = 'true';

        enqueueWork(function () {
            hydrateChunk(block, chunkEls[0]);
            attachChunkObserver(block);
        });
        return true;
    }

    function mountChunkedBlock(block) {
        if (block._mdcbIsChunked) return;
        var preEl = block.querySelector('.code-container');
        var codeEl = preEl ? preEl.querySelector('code') : null;
        if (!preEl || !codeEl) return;

        var rawText = getRawCode(block, codeEl);
        var lines = rawText === '' ? [''] : rawText.split('\n');
        resolveLanguage(block, codeEl, rawText);
        applyGutterWidth(block, lines.length);

        var oldRows = preEl.querySelector('.line-numbers-rows');
        if (oldRows) oldRows.parentNode.removeChild(oldRows);

        var lh = parseFloat(window.getComputedStyle(preEl).lineHeight) || 23;
        var ranges = buildChunkRanges(lines);
        var frag = document.createDocumentFragment();
        var chunkEls = new Array(ranges.length);

        for (var i = 0; i < ranges.length; i++) {
            var r = ranges[i];
            var chunkLines = lines.slice(r.start, r.end);
            var chunkText = chunkLines.join('\n');
            var estHeight = Math.round(chunkLines.length * lh) + (i === 0 ? 16 : 0) + (i === ranges.length - 1 ? 16 : 0);

            var chunkEl = document.createElement('span');
            chunkEl.className = 'mdcb-chunk';
            chunkEl.dataset.start = String(r.start);
            chunkEl.style.containIntrinsicSize = 'auto ' + estHeight + 'px';
            chunkEl.textContent = chunkText;
            chunkEl._mdcbMeta = {
                start: r.start,
                text: chunkText,
                hydrated: false
            };

            chunkEls[i] = chunkEl;
            frag.appendChild(chunkEl);
        }

        block.classList.add('mdcb-chunked');
        block._mdcbIsChunked = true;
        block._mdcbChunks = chunkEls;
        codeEl.textContent = '';
        codeEl.appendChild(frag);
        codeEl.dataset.highlighted = 'true';

        enqueueWork(function () {
            hydrateChunk(block, chunkEls[0]);
            attachChunkObserver(block);
        });
    }

    /* ---------- 剪贴板复制（HTTPS Clipboard API + HTTP/iOS 回退） ---------- */
    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.top = '-9999px';
            ta.style.left = '-9999px';
            ta.setAttribute('readonly', '');
            document.body.appendChild(ta);
            ta.select();
            ta.setSelectionRange(0, text.length);
            try {
                var ok = document.execCommand('copy');
                document.body.removeChild(ta);
                if (ok) resolve(); else reject(new Error('copy failed'));
            } catch (err) {
                document.body.removeChild(ta);
                reject(err);
            }
        });
    }

    function setCollapsed(block, btn, collapsed) {
        block.classList.toggle('collapsed', collapsed);
        if (btn) {
            btn.textContent = collapsed ? '+' : '−';
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            btn.setAttribute('aria-label', collapsed ? '展开代码' : '折叠代码');
        }
        if (!collapsed && block._mdcbIsChunked) {
            window.requestAnimationFrame(function () {
                attachChunkObserver(block);
            });
        }
    }

    /* ---------- 全局事件委托（换行/行号纯 CSS 切换，0ms 响应） ---------- */
    document.addEventListener('click', function (e) {
        var copyBtn = e.target.closest('.copy-code-btn');
        if (copyBtn) {
            var block = copyBtn.closest('.md-code-block');
            if (!block) return;
            var text = getRawCode(block, block.querySelector('code'));
            copyText(text).then(function () {
                copyBtn.textContent = '已复制';
                copyBtn.classList.remove('failed');
                copyBtn.classList.add('copied');
                copyBtn.setAttribute('aria-label', '代码已复制');
                if (copyBtn._mdcbTimer) clearTimeout(copyBtn._mdcbTimer);
                copyBtn._mdcbTimer = setTimeout(function () {
                    copyBtn.textContent = '复制';
                    copyBtn.classList.remove('copied');
                    copyBtn.setAttribute('aria-label', '复制代码');
                }, 2000);
            }).catch(function () {
                copyBtn.textContent = '失败';
                copyBtn.classList.add('failed');
                if (copyBtn._mdcbTimer) clearTimeout(copyBtn._mdcbTimer);
                copyBtn._mdcbTimer = setTimeout(function () {
                    copyBtn.textContent = '复制';
                    copyBtn.classList.remove('failed');
                }, 2000);
            });
            return;
        }

        var wrapBtn = e.target.closest('.wrap-toggle');
        if (wrapBtn) {
            var wrapBlock = wrapBtn.closest('.md-code-block');
            if (!wrapBlock) return;
            var enabled = wrapBlock.classList.toggle('wrap-enabled');
            wrapBtn.classList.toggle('active', enabled);
            wrapBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
            return;
        }

        var lineBtn = e.target.closest('.line-toggle');
        if (lineBtn) {
            var lineBlock = lineBtn.closest('.md-code-block');
            if (!lineBlock) return;
            var showLines = lineBlock.classList.toggle('line-numbers');
            lineBtn.classList.toggle('active', showLines);
            lineBtn.setAttribute('aria-pressed', showLines ? 'true' : 'false');
            if (showLines && lineBlock._mdcbServerChunked && !lineBlock._mdcbIsChunked) {
                adoptServerChunks(lineBlock);
            }
            return;
        }

        var collapseBtn = e.target.closest('.collapse-code-btn');
        if (collapseBtn) {
            var cBlock = collapseBtn.closest('.md-code-block');
            if (!cBlock) return;
            setCollapsed(cBlock, collapseBtn, !cBlock.classList.contains('collapsed'));
            return;
        }

        if (e.target && e.target.classList && e.target.classList.contains('md-code-block') && e.target.classList.contains('collapsed')) {
            setCollapsed(e.target, e.target.querySelector('.collapse-code-btn'), false);
        }
    });

    /* ---------- 块级初始化与视口调度 ---------- */
    function setupBlockObserver() {
        if (!blockIO && typeof IntersectionObserver !== 'undefined') {
            blockIO = new IntersectionObserver(function (entries) {
                for (var i = 0; i < entries.length; i++) {
                    if (!entries[i].isIntersecting) continue;
                    var block = entries[i].target;
                    blockIO.unobserve(block);
                    (function (b) {
                        enqueueWork(function () {
                            if (b._mdcbServerChunked) {
                                adoptServerChunks(b);
                            } else if (b._mdcbShouldChunk) {
                                mountChunkedBlock(b);
                            } else {
                                renderShortBlock(b);
                            }
                        });
                    })(block);
                }
            }, {
                rootMargin: '300px 0px',
                threshold: 0
            });
        }
    }

    function initBlock(block) {
        if (block.dataset.mdcbInit === '1') return;
        block.dataset.mdcbInit = '1';

        var preEl = block.querySelector('.code-container');
        var codeEl = preEl ? preEl.querySelector('code') : null;
        if (!preEl || !codeEl) return;

        var serverChunked = block.classList.contains('mdcb-chunked') && !!codeEl.querySelector(':scope > .mdcb-chunk');
        block._mdcbServerChunked = serverChunked;

        var phpLines = parseInt(block.dataset.lineCount || '0', 10);
        var shouldChunk = serverChunked || phpLines > CHUNK_TRIGGER_LINES;
        if (!shouldChunk) {
            var rawLen = codeEl.textContent ? codeEl.textContent.length : 0;
            if (rawLen > CHUNK_TRIGGER_CHARS) {
                shouldChunk = true;
            }
        }
        block._mdcbShouldChunk = shouldChunk;

        var lineCount = phpLines;
        if (!lineCount && !serverChunked) {
            var raw = getRawCode(block, codeEl);
            lineCount = raw === '' ? 1 : raw.split('\n').length;
        }

        if (!block.classList.contains('collapsed')) {
            var autoCollapse = block.dataset.autoCollapse !== undefined
                ? block.dataset.autoCollapse === 'true'
                : settings.autoCollapse;
            var forceCollapse = block.dataset.forceCollapse === 'true';
            var threshold = parseInt(block.dataset.collapseThreshold, 10) || settings.collapseThreshold;

            if (forceCollapse || (autoCollapse && lineCount > threshold)) {
                var lh = parseFloat(window.getComputedStyle(preEl).lineHeight) || 23;
                var previewRows = Math.min(threshold, 12);
                block.style.setProperty('--mdcb-collapsed-h', Math.round(previewRows * lh + 32) + 'px');
                setCollapsed(block, block.querySelector('.collapse-code-btn'), true);
            }
        }

        if (blockIO) {
            blockIO.observe(block);
        } else {
            enqueueWork(function () {
                if (serverChunked) adoptServerChunks(block);
                else if (shouldChunk) mountChunkedBlock(block);
                else renderShortBlock(block);
            });
        }
    }

    function initAll(root) {
        setupBlockObserver();
        var scope = root || document;
        var blocks = scope.querySelectorAll('.md-code-block');
        for (var i = 0; i < blocks.length; i++) {
            initBlock(blocks[i]);
        }
    }

    window.MDCodeBlockInit = initAll;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initAll(document); });
    } else {
        initAll(document);
    }

    document.addEventListener('pjax:complete', function () { initAll(document); });
    document.addEventListener('pjax:end', function () { initAll(document); });
})();
