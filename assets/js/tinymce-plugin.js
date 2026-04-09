(function() {
    tinymce.PluginManager.add('md_code_plugin', function(editor, url) {
        // 添加代码块按钮
        editor.addButton('md_code_button', {
            text: '代码块',
            icon: 'code',
            tooltip: '插入代码块',
            onclick: function() {
                editor.windowManager.open({
                    title: '插入代码块',
                    body: [
                        {
                            type: 'listbox',
                            name: 'lang',
                            label: '编程语言',
                            values: [
                                {text: '自动检测', value: ''},
                                {text: 'HTML', value: 'html'},
                                {text: 'CSS', value: 'css'},
                                {text: 'JavaScript', value: 'javascript'},
                                {text: 'PHP', value: 'php'},
                                {text: 'Python', value: 'python'},
                                {text: 'Java', value: 'java'},
                                {text: 'SQL', value: 'sql'},
                                {text: 'Bash/Shell', value: 'bash'},
                                {text: 'JSON', value: 'json'},
                                {text: 'XML', value: 'xml'},
                                {text: 'Markdown', value: 'markdown'},
                                {text: 'C', value: 'c'},
                                {text: 'C++', value: 'cpp'},
                                {text: 'C#', value: 'csharp'},
                                {text: 'Ruby', value: 'ruby'},
                                {text: 'Go', value: 'go'},
                                {text: 'TypeScript', value: 'typescript'},
                                {text: 'Swift', value: 'swift'},
                                {text: 'Kotlin', value: 'kotlin'},
                                {text: 'Rust', value: 'rust'},
                                {text: 'YAML', value: 'yaml'},
                                {text: 'INI', value: 'ini'},
                                {text: 'Batch', value: 'batch'},
                                {text: 'PowerShell', value: 'powershell'}
                            ]
                        },
                        {
                            type: 'textbox',
                            name: 'title',
                            label: '标题（可选）',
                            value: ''
                        },
                        {
                            type: 'textbox',
                            name: 'code',
                            label: '代码内容',
                            multiline: true,
                            rows: 15,
                            minWidth: 400,
                            value: '',
                            style: 'font-family: "SFMono-Regular", Consolas, "Liberation Mono", Menlo, "Courier New", Courier, monospace; font-size: 13px; line-height: 1.5;'
                        }
                    ],
                    onsubmit: function(e) {
                        var lang = e.data.lang ? ' lang="' + tinymce.DOM.encode(e.data.lang) + '"' : '';
                        var title = e.data.title ? ' title="' + tinymce.DOM.encode(e.data.title) + '"' : '';
                        var code = tinymce.DOM.encode(e.data.code);

                        var shortcode = '[code' + lang + title + ']' + code + '[/code]';
                        editor.insertContent(shortcode);
                    }
                });
            }
        });

        // 添加快捷键 Ctrl+Shift+C
        editor.addShortcut('ctrl+shift+c', '插入代码块', function() {
            editor.windowManager.open({
                title: '插入代码块',
                body: [
                    {
                        type: 'textbox',
                        name: 'code',
                        label: '代码内容',
                        multiline: true,
                        rows: 10,
                        value: ''
                    }
                ],
                onsubmit: function(e) {
                    var code = tinymce.DOM.encode(e.data.code);
                    editor.insertContent('[code]' + code + '[/code]');
                }
            });
        });

        // 添加上下文菜单
        editor.on('contextmenu', function(e) {
            var selectedContent = editor.selection.getContent();
            if (selectedContent.indexOf('[code') !== -1 || selectedContent.indexOf('[/code]') !== -1) {
                e.preventDefault();

                var menuItems = [];
                menuItems.push({
                    text: '编辑代码块',
                    onclick: function() {
                        // 提取短代码内容
                        var content = editor.selection.getContent();
                        var langMatch = content.match(/lang="([^"]*)"/);
                        var titleMatch = content.match(/title="([^"]*)"/);
                        var codeMatch = content.match(/\[\s*code[^\]]*\](.*?)\[\/code\s*\]/s);

                        editor.windowManager.open({
                            title: '编辑代码块',
                            body: [
                                {
                                    type: 'listbox',
                                    name: 'lang',
                                    label: '编程语言',
                                    values: [
                                        {text: '自动检测', value: ''},
                                        {text: 'HTML', value: 'html'},
                                        {text: 'CSS', value: 'css'},
                                        {text: 'JavaScript', value: 'javascript'},
                                        {text: 'PHP', value: 'php'},
                                        {text: 'Python', value: 'python'},
                                        {text: 'Java', value: 'java'},
                                        {text: 'SQL', value: 'sql'},
                                        {text: 'Bash/Shell', value: 'bash'},
                                        {text: 'JSON', value: 'json'},
                                        {text: 'XML', value: 'xml'},
                                        {text: 'Markdown', value: 'markdown'}
                                    ],
                                    value: langMatch ? langMatch[1] : ''
                                },
                                {
                                    type: 'textbox',
                                    name: 'title',
                                    label: '标题（可选）',
                                    value: titleMatch ? titleMatch[1] : ''
                                },
                                {
                                    type: 'textbox',
                                    name: 'code',
                                    label: '代码内容',
                                    multiline: true,
                                    rows: 15,
                                    value: codeMatch ? tinymce.DOM.decode(codeMatch[1]) : ''
                                }
                            ],
                            onsubmit: function(e) {
                                var lang = e.data.lang ? ' lang="' + tinymce.DOM.encode(e.data.lang) + '"' : '';
                                var title = e.data.title ? ' title="' + tinymce.DOM.encode(e.data.title) + '"' : '';
                                var code = tinymce.DOM.encode(e.data.code);

                                var shortcode = '[code' + lang + title + ']' + code + '[/code]';
                                editor.selection.setContent(shortcode);
                            }
                        });
                    }
                });

                // 显示自定义菜单
                e.menu = menuItems;
            }
        });

        // 添加格式化短代码的功能
        editor.addCommand('format_code_shortcode', function() {
            var content = editor.getContent();

            // 查找并格式化短代码
            var formattedContent = content.replace(/\[\s*code([^\]]*)\](.*?)\[\/code\s*\]/gs, function(match, attrs, code) {
                // 清理属性
                var cleanAttrs = attrs.replace(/\s+/g, ' ').trim();
                var cleanCode = code.replace(/^\s+|\s+$/g, '');

                return '[code' + (cleanAttrs ? ' ' + cleanAttrs : '') + ']' + cleanCode + '[/code]';
            });

            editor.setContent(formattedContent);
        });

        // 添加预览短代码的功能
        editor.on('BeforeSetContent', function(e) {
            if (e.content) {
                // 将短代码转换为预览
                e.content = e.content.replace(/\[\s*code([^\]]*)\](.*?)\[\/code\s*\]/gs, function(match, attrs, code) {
                    var langMatch = attrs.match(/lang="([^"]*)"/);
                    var titleMatch = attrs.match(/title="([^"]*)"/);
                    var lang = langMatch ? langMatch[1] : '';
                    var title = titleMatch ? titleMatch[1] : '代码';

                    var preview = '<div class="md-code-block-preview" data-mce-shortcode="' +
                        tinymce.DOM.encode(match) +
                        '" style="background: #f6f8fa; border: 1px solid #e1e4e8; border-radius: 6px; margin: 1em 0; overflow: hidden;">' +
                        '<div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 12px; background: #24292e; color: #959da5; font-size: 12px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Helvetica, Arial, sans-serif; border-bottom: 1px solid #444d56;">' +
                        '<span style="font-weight: 500;">' + (title || (lang ? lang.toUpperCase() : '代码')) + '</span>' +
                        '<button style="background: #444d56; color: #fff; border: none; padding: 4px 12px; border-radius: 4px; font-size: 12px; cursor: pointer;">复制代码</button>' +
                        '</div>' +
                        '<pre style="margin: 0; padding: 16px; overflow: auto; font-family: \'SFMono-Regular\', Consolas, \'Liberation Mono\', Menlo, \'Courier New\', Courier, monospace; font-size: 13px; line-height: 1.5; color: #24292e; white-space: pre-wrap; word-wrap: break-word;">' +
                        tinymce.DOM.encode(code.trim()) +
                        '</pre>' +
                        '</div>';

                    return preview;
                });
            }
        });

        // 将预览转换回短代码
        editor.on('PostProcess', function(e) {
            if (e.content) {
                e.content = e.content.replace(/<div[^>]*class="md-code-block-preview"[^>]*data-mce-shortcode="([^"]*)"[^>]*>[\s\S]*?<\/div>/g, function(match, shortcode) {
                    return tinymce.DOM.decode(shortcode);
                });
            }
        });
    });
})();