/**
 * md-code-block.js
 * 折叠阈值用于控制代码框高度
 */
(function () {
    'use strict';

    var rawSettings = window.MDCodeBlockSettings || {};

    var settings = {
        showLineNumbers: rawSettings.showLineNumbers === '1' || rawSettings.showLineNumbers === true,
        showCopyButton: rawSettings.showCopyButton === '1' || rawSettings.showCopyButton === true,
        showCollapseButton: rawSettings.showCollapseButton === '1' || rawSettings.showCollapseButton === true,
        wrapDefault: rawSettings.wrapDefault === '1' || rawSettings.wrapDefault === true,
        autoCollapse: rawSettings.autoCollapse === '1' || rawSettings.autoCollapse === true,
        collapseThreshold: parseInt(rawSettings.collapseThreshold, 10) || 20
    };

    /* ---------- 复制按钮 ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.copy-code-btn');
        if (!btn) return;
        var block = btn.closest('.md-code-block');
        if (!block) return;
        var code = block.querySelector('code');
        if (!code) return;
        var text = code.textContent || '';
        navigator.clipboard.writeText(text).then(function () {
            btn.textContent = '已复制';
            btn.classList.add('copied');
            setTimeout(function () {
                btn.textContent = '复制';
                btn.classList.remove('copied');
            }, 2000);
        }).catch(function () {
            btn.textContent = '失败';
            btn.classList.add('failed');
            setTimeout(function () {
                btn.textContent = '复制';
                btn.classList.remove('failed');
            }, 2000);
        });
    });

    /* ---------- 折叠按钮 ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.collapse-code-btn');
        if (!btn) return;
        var block = btn.closest('.md-code-block');
        if (!block) return;
        var container = block.querySelector('.code-container');
        if (!container) return;

        if (container.style.display === 'none') {
            container.style.display = '';
            btn.textContent = '−';
        } else {
            container.style.display = 'none';
            btn.textContent = '+';
        }
    });

    /* ---------- 换行开关 ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.wrap-toggle');
        if (!btn) return;
        var block = btn.closest('.md-code-block');
        if (!block) return;
        if (block.classList.contains('wrap-enabled')) {
            block.classList.remove('wrap-enabled');
            btn.textContent = '换行';
            btn.classList.remove('active');
        } else {
            block.classList.add('wrap-enabled');
            btn.textContent = '不换';
            btn.classList.add('active');
        }
    });

    /* ---------- 行号开关 ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.line-toggle');
        if (!btn) return;
        var block = btn.closest('.md-code-block');
        if (!block) return;
        if (block.classList.contains('line-numbers')) {
            block.classList.remove('line-numbers');
            var nums = block.querySelector('.line-numbers-rows');
            if (nums) nums.remove();
            btn.textContent = '行号';
            btn.classList.remove('active');
        } else {
            block.classList.add('line-numbers');
            addLineNumbers(block);
            btn.textContent = '无号';
            btn.classList.add('active');
        }
    });

    /* ---------- 添加行号 ---------- */
    function addLineNumbers(block) {
        var code = block.querySelector('code');
        if (!code) return;

        var oldRows = block.querySelector('.line-numbers-rows');
        if (oldRows) oldRows.remove();

        var container = block.querySelector('.code-container');
        var text = code.textContent || '';
        var lines = text.split('\n');
        var lineCount = lines.length;

        if (lines.length > 0 && lines[lines.length - 1].trim() === '') {
            lineCount--;
        }

        var rowsHtml = '<span>1</span>';
        for (var i = 2; i <= lineCount; i++) {
            rowsHtml += '<span>' + i + '</span>';
        }

        var nums = document.createElement('span');
        nums.className = 'line-numbers-rows';
        nums.innerHTML = rowsHtml;
        container.insertBefore(nums, container.firstChild);
    }

    /* ---------- 自动语言检测 ---------- */
    function detectLanguage(text) {
        var t = text.trimStart();
        /* shebang 优先 */
        if (/^#!\s*\/.*\bpython/i.test(t)) return 'python';
        if (/^#!\s*\/.*\b(bash|sh|zsh)\b/i.test(t)) return 'bash';
        /* cron 表达式 */
        if (/^\s*\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+/.test(t)) return 'bash';
        /* PHP */
        if (/<\?php/i.test(t) || /\$\w+\s*=[^=]/.test(t) && /->/.test(t)) return 'php';
        if (/^\s*<\?/i.test(t)) return 'php';
        /* Python */
        if (/^\s*(import |from \w+ import )/.test(t)) return 'python';
        if (/\bdef\s+\w+\s*\(/.test(t) && /\bself\b/.test(t)) return 'python';
        if (/\bprint\s*\(/.test(t) && /^\s*(import |from |def |class )/m.test(t)) return 'python';
        /* SQL */
        if (/^\s*(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|DROP)\b/i.test(t)) return 'sql';
        /* YAML */
        if (/^\w+:\s*\S/m.test(t) && !/[{;]/.test(t.substring(0, 200))) return 'yaml';
        /* JSON */
        if (/^\s*[{\[]/.test(t) && /\}\s*$|\]\s*$/.test(t)) return 'json';
        /* Go */
        if (/^\s*package\s+\w+/.test(t) && /\bfunc\s+\w+/.test(t)) return 'go';
        /* Java */
        if (/^\s*package\s+\w+/.test(t) && /\b(public|private|protected)\s+(class|interface|enum)\s/.test(t)) return 'java';
        /* TypeScript */
        if (/:s*(string|number|boolean|any)\b/.test(t) && /\b(const|let|var|function|interface|type)\b/.test(t)) return 'typescript';
        /* JavaScript (fallback for C-like) */
        if (/\b(function|const|let|var|=>|console\.log)\b/.test(t)) return 'javascript';
        /* Shell 通用 */
        if (/^\s*(export |source |apt|yum|dnf|echo |cd |mkdir |cp |mv |rm |cat |grep |curl |wget |chmod |chown )/m.test(t)) return 'bash';
        /* C/C++ */
        if (/#\s*include\s*[<"]/.test(t)) return 'cpp';
        /* Ruby */
        if (/\b(def\s+end|puts\s|require\s)/.test(t)) return 'ruby';
        /* Rust */
        if (/\b(fn\s+main|let\s+mut|println!)\b/.test(t)) return 'rust';
        /* 默认 plain */
        return 'plain';
    }

    /* ---------- 安全高亮 ---------- */
    function safeHighlight(el) {
        if (typeof Prism === 'undefined') return;
        if (el.dataset.highlighted === 'true') return;
        try {
            Prism.highlightElement(el);
            el.dataset.highlighted = 'true';
        } catch (err) {
            console.error('[md-code-block] Prism error:', err);
        }
    }

    var schedule = window.requestIdleCallback
        ? function (fn) { window.requestIdleCallback(fn, { timeout: 300 }); }
        : function (fn) { setTimeout(fn, 0); };

    /* ---------- 应用高度限制 ---------- */
    function applyHeightLimit(block) {
        if (settings.autoCollapse === true && settings.collapseThreshold > 0) {
            var container = block.querySelector('.code-container');
            if (container) {
                var computedStyle = getComputedStyle(container);
                var lineHeight = parseFloat(computedStyle.lineHeight);
                var fontSize = parseFloat(computedStyle.fontSize);
                var paddingTop = parseFloat(computedStyle.paddingTop) || 16;
                var paddingBottom = parseFloat(computedStyle.paddingBottom) || 16;

                if (isNaN(lineHeight) || lineHeight === 0) {
                    lineHeight = fontSize * 1.6;
                }

                var maxHeight = (lineHeight * settings.collapseThreshold) + paddingTop + paddingBottom;

                container.style.maxHeight = maxHeight + 'px';
                container.style.overflowY = 'auto';
                container.style.position = 'relative';
                container.style.setProperty('--scroll-hint-light', 'linear-gradient(to bottom, transparent 90%, rgba(246,248,250,0.9) 100%)');
                container.style.setProperty('--scroll-hint-dark', 'linear-gradient(to bottom, transparent 90%, rgba(13,17,23,0.9) 100%)');

                if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    container.style.backgroundImage = 'var(--scroll-hint-dark)';
                } else {
                    container.style.backgroundImage = 'var(--scroll-hint-light)';
                }

                container.style.backgroundRepeat = 'no-repeat';
                container.style.backgroundSize = '100% 100%';
            }
        }
    }

    /* ---------- IntersectionObserver ---------- */
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting) return;
            var block = entry.target;
            io.unobserve(block);

            schedule(function () {
                var codeEl = block.querySelector('code');
                if (!codeEl) return;

                if (!codeEl.className || !codeEl.className.includes('language-')) {
                    var lang = detectLanguage(codeEl.textContent || '');
                    if (lang !== 'plain') {
                        codeEl.className = 'language-' + lang;
                    }
                }

                safeHighlight(codeEl);

                if (block.classList.contains('line-numbers')) {
                    addLineNumbers(block);
                }
            });
        });
    }, {
        rootMargin: '150px 0px',
        threshold: 0
    });

    /* ---------- 启动 ---------- */
    function init() {
        var blocks = document.querySelectorAll('.md-code-block:not([data-prism-done])');

        for (var i = 0; i < blocks.length; i++) {
            var block = blocks[i];
            block.setAttribute('data-prism-done', '');

            if (settings.wrapDefault !== false) {
                block.classList.add('wrap-enabled');
            }
            if (settings.showLineNumbers !== false) {
                block.classList.add('line-numbers');
            }

            applyHeightLimit(block);

            io.observe(block);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    /* ---------- 监听主题变化，更新滚动提示 ---------- */
    if (window.matchMedia) {
        var colorSchemeQuery = window.matchMedia('(prefers-color-scheme: dark)');
        colorSchemeQuery.addEventListener('change', function() {
            var blocks = document.querySelectorAll('.md-code-block');
            blocks.forEach(function(block) {
                var container = block.querySelector('.code-container');
                if (container && container.style.maxHeight) {
                    if (colorSchemeQuery.matches) {
                        container.style.backgroundImage = 'var(--scroll-hint-dark)';
                    } else {
                        container.style.backgroundImage = 'var(--scroll-hint-light)';
                    }
                }
            });
        });
    }

})();