/**
 * TinyMCE 经典编辑器代码块插件 (v2.3.0)
 * 修复 PostProcess 正则提前截断内层 </div> 导致标签残留的问题
 */
(function () {
    'use strict';

    var LANGUAGES = [
        { text: '自动检测', value: '' },
        { text: 'Bash / Shell', value: 'bash' },
        { text: 'PHP', value: 'php' },
        { text: 'JavaScript', value: 'javascript' },
        { text: 'TypeScript', value: 'typescript' },
        { text: 'Python', value: 'python' },
        { text: 'HTML', value: 'html' },
        { text: 'CSS', value: 'css' },
        { text: 'SQL', value: 'sql' },
        { text: 'JSON', value: 'json' },
        { text: 'YAML', value: 'yaml' },
        { text: 'XML', value: 'xml' },
        { text: 'Markdown', value: 'markdown' },
        { text: 'C', value: 'c' },
        { text: 'C++', value: 'cpp' },
        { text: 'C#', value: 'csharp' },
        { text: 'Java', value: 'java' },
        { text: 'Go', value: 'go' },
        { text: 'Rust', value: 'rust' },
        { text: 'Ruby', value: 'ruby' },
        { text: 'Swift', value: 'swift' },
        { text: 'Kotlin', value: 'kotlin' },
        { text: 'Dockerfile', value: 'docker' },
        { text: 'Nginx', value: 'nginx' },
        { text: 'INI', value: 'ini' },
        { text: 'Batch', value: 'batch' },
        { text: 'PowerShell', value: 'powershell' }
    ];

    function buildShortcode(lang, title, code) {
        var attrLang = lang ? ' lang="' + tinymce.DOM.encode(lang) + '"' : '';
        var attrTitle = title ? ' title="' + tinymce.DOM.encode(title) + '"' : '';
        return '[code' + attrLang + attrTitle + ']' + tinymce.DOM.encode(code || '') + '[/code]';
    }

    function openCodeDialog(editor, initial, onSave) {
        editor.windowManager.open({
            title: initial.isEdit ? '编辑代码块' : '插入代码块',
            body: [
                {
                    type: 'listbox',
                    name: 'lang',
                    label: '编程语言',
                    values: LANGUAGES,
                    value: initial.lang || ''
                },
                {
                    type: 'textbox',
                    name: 'title',
                    label: '标题（可选）',
                    value: initial.title || ''
                },
                {
                    type: 'textbox',
                    name: 'code',
                    label: '代码内容',
                    multiline: true,
                    rows: 15,
                    minWidth: 460,
                    value: initial.code || '',
                    style: 'font-family: "JetBrains Mono", Consolas, Menlo, monospace; font-size: 13px; line-height: 1.55;'
                }
            ],
            onsubmit: function (e) {
                onSave(buildShortcode(e.data.lang, e.data.title, e.data.code));
            }
        });
    }

    tinymce.PluginManager.add('md_code_plugin', function (editor) {
        editor.addButton('md_code_button', {
            text: '代码块',
            icon: 'code',
            tooltip: '插入代码块 (Ctrl+Shift+C)',
            onclick: function () {
                var selected = editor.selection.getContent({ format: 'text' }) || '';
                openCodeDialog(editor, { code: selected }, function (shortcode) {
                    editor.insertContent(shortcode);
                });
            }
        });

        editor.addShortcut('ctrl+shift+c', '插入代码块', function () {
            var selected = editor.selection.getContent({ format: 'text' }) || '';
            openCodeDialog(editor, { code: selected }, function (shortcode) {
                editor.insertContent(shortcode);
            });
        });

        editor.on('contextmenu', function (e) {
            var selectedContent = editor.selection.getContent();
            if (selectedContent.indexOf('[code') === -1 && selectedContent.indexOf('md-code-block-preview') === -1) {
                return;
            }
            e.preventDefault();
            e.menu = [{
                text: '编辑代码块',
                onclick: function () {
                    var raw = selectedContent;
                    var previewMatch = raw.match(/data-mce-shortcode="([^"]*)"/);
                    if (previewMatch) {
                        raw = tinymce.DOM.decode(previewMatch[1]);
                    }
                    var langMatch = raw.match(/lang="([^"]*)"/);
                    var titleMatch = raw.match(/title="([^"]*)"/);
                    var codeMatch = raw.match(/\[\s*code[^\]]*\]([\s\S]*?)\[\/code\s*\]/);

                    openCodeDialog(editor, {
                        isEdit: true,
                        lang: langMatch ? tinymce.DOM.decode(langMatch[1]) : '',
                        title: titleMatch ? tinymce.DOM.decode(titleMatch[1]) : '',
                        code: codeMatch ? tinymce.DOM.decode(codeMatch[1]) : ''
                    }, function (shortcode) {
                        editor.selection.setContent(shortcode);
                    });
                }
            }];
        });

        // 预览转换（使用无嵌套 div 的 <pre> 占位，彻底杜绝 PostProcess 正则截断泄漏）
        editor.on('BeforeSetContent', function (e) {
            if (!e.content || e.content.indexOf('[code') === -1) return;
            e.content = e.content.replace(/\[\s*code([^\]]*)\]([\s\S]*?)\[\/code\s*\]/g, function (match, attrs, code) {
                var langMatch = attrs.match(/lang="([^"]*)"/);
                var titleMatch = attrs.match(/title="([^"]*)"/);
                var label = (titleMatch && titleMatch[1]) || (langMatch && langMatch[1] ? langMatch[1].toUpperCase() : '代码');
                return '<pre class="md-code-block-preview" contenteditable="false" data-mce-shortcode="' +
                    tinymce.DOM.encode(match) +
                    '" data-mdcb-label="' + tinymce.DOM.encode(label) +
                    '" style="background:#f6f8fa;border:1px solid #d0d7de;border-radius:8px;padding:12px 14px;margin:1em 0;font-family:Consolas,Menlo,monospace;font-size:13px;line-height:1.55;color:#24292f;white-space:pre-wrap;overflow:auto;">' +
                    tinymce.DOM.encode(tinymce.DOM.decode(code).replace(/^\r?\n|\r?\n$/g, '')) +
                    '</pre>';
            });
        });

        // 完整还原短代码（单层 <pre> 标签匹配无嵌套歧义，零数据丢失）
        editor.on('PostProcess', function (e) {
            if (!e.content || e.content.indexOf('md-code-block-preview') === -1) return;
            e.content = e.content.replace(/<pre[^>]*class="[^"]*md-code-block-preview[^"]*"[^>]*data-mce-shortcode="([^"]*)"[^>]*>[\s\S]*?<\/pre>/g, function (match, shortcode) {
                return tinymce.DOM.decode(shortcode);
            });
        });
    });
})();
