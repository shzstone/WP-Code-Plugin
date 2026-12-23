/**
 * Gutenberg 自定义代码块（v2.3.0）
 * 使用原生 wp.element.createElement 编写，无需打包编译即可直接在浏览器运行
 */
(function (wp) {
    'use strict';

    if (!wp || !wp.blocks || !wp.element || !wp.components) {
        return;
    }

    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var registerBlockType = wp.blocks.registerBlockType;
    var blockEditor = wp.blockEditor || wp.editor;
    var InspectorControls = blockEditor.InspectorControls;
    var TextareaControl = wp.components.TextareaControl;
    var SelectControl = wp.components.SelectControl;
    var TextControl = wp.components.TextControl;
    var PanelBody = wp.components.PanelBody;
    var ToggleControl = wp.components.ToggleControl;
    var Button = wp.components.Button;
    var __ = (wp.i18n && wp.i18n.__) ? wp.i18n.__ : function (s) { return s; };

    var LANGUAGES = [
        { value: '', label: __('自动检测', 'markdown-code-block') },
        { value: 'bash', label: 'Bash / Shell' },
        { value: 'php', label: 'PHP' },
        { value: 'javascript', label: 'JavaScript' },
        { value: 'typescript', label: 'TypeScript' },
        { value: 'python', label: 'Python' },
        { value: 'html', label: 'HTML' },
        { value: 'css', label: 'CSS' },
        { value: 'sql', label: 'SQL' },
        { value: 'json', label: 'JSON' },
        { value: 'yaml', label: 'YAML' },
        { value: 'xml', label: 'XML' },
        { value: 'markdown', label: 'Markdown' },
        { value: 'c', label: 'C' },
        { value: 'cpp', label: 'C++' },
        { value: 'csharp', label: 'C#' },
        { value: 'java', label: 'Java' },
        { value: 'go', label: 'Go' },
        { value: 'rust', label: 'Rust' },
        { value: 'ruby', label: 'Ruby' },
        { value: 'swift', label: 'Swift' },
        { value: 'kotlin', label: 'Kotlin' },
        { value: 'docker', label: 'Dockerfile' },
        { value: 'nginx', label: 'Nginx' },
        { value: 'ini', label: 'INI' },
        { value: 'powershell', label: 'PowerShell' },
        { value: 'batch', label: 'Batch' },
        { value: 'plaintext', label: 'Plain Text' }
    ];

    registerBlockType('markdown-code/code', {
        title: __('Markdown 代码块', 'markdown-code-block'),
        description: __('插入带有语法高亮与交互工具栏的 Markdown 风格代码块', 'markdown-code-block'),
        icon: 'editor-code',
        category: 'formatting',
        keywords: [
            __('代码', 'markdown-code-block'),
            __('高亮', 'markdown-code-block'),
            'code',
            'markdown'
        ],

        attributes: {
            content: {
                type: 'string',
                source: 'text',
                selector: 'code',
                default: ''
            },
            language: {
                type: 'string',
                default: ''
            },
            title: {
                type: 'string',
                default: ''
            },
            showLineNumbers: {
                type: 'boolean',
                default: false
            },
            showCopyButton: {
                type: 'boolean',
                default: true
            }
        },

        edit: function (props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            var content = attributes.content || '';
            var language = attributes.language || '';
            var title = attributes.title || '';
            var showLineNumbers = !!attributes.showLineNumbers;
            var showCopyButton = attributes.showCopyButton !== false;
            var headerLabel = title || (language ? language.toUpperCase() : __('代码', 'markdown-code-block'));

            return el(
                Fragment,
                null,
                el(
                    InspectorControls,
                    null,
                    el(
                        PanelBody,
                        { title: __('代码块设置', 'markdown-code-block'), initialOpen: true },
                        el(SelectControl, {
                            label: __('编程语言', 'markdown-code-block'),
                            value: language,
                            options: LANGUAGES,
                            onChange: function (value) { setAttributes({ language: value }); }
                        }),
                        el(TextControl, {
                            label: __('标题 / 文件名', 'markdown-code-block'),
                            value: title,
                            onChange: function (value) { setAttributes({ title: value }); },
                            help: __('可选，留空将显示语言名称', 'markdown-code-block')
                        }),
                        el(ToggleControl, {
                            label: __('显示行号', 'markdown-code-block'),
                            checked: showLineNumbers,
                            onChange: function (value) { setAttributes({ showLineNumbers: value }); }
                        }),
                        el(ToggleControl, {
                            label: __('显示复制按钮', 'markdown-code-block'),
                            checked: showCopyButton,
                            onChange: function (value) { setAttributes({ showCopyButton: value }); }
                        }),
                        el(
                            'div',
                            { style: { marginTop: '14px', display: 'flex', gap: '8px' } },
                            el(
                                Button,
                                {
                                    variant: 'secondary',
                                    isSecondary: true,
                                    onClick: function () {
                                        if (navigator.clipboard && navigator.clipboard.readText) {
                                            navigator.clipboard.readText().then(function (text) {
                                                setAttributes({ content: text });
                                            }).catch(function () {
                                                window.alert(__('无法读取剪贴板内容，请直接在代码区粘贴', 'markdown-code-block'));
                                            });
                                        }
                                    }
                                },
                                __('从剪贴板粘贴', 'markdown-code-block')
                            ),
                            el(
                                Button,
                                {
                                    variant: 'secondary',
                                    isDestructive: true,
                                    onClick: function () {
                                        if (window.confirm(__('确认要清空当前代码块内容与设置吗？', 'markdown-code-block'))) {
                                            setAttributes({
                                                content: '',
                                                language: '',
                                                title: '',
                                                showLineNumbers: false,
                                                showCopyButton: true
                                            });
                                        }
                                    }
                                },
                                __('重置', 'markdown-code-block')
                            )
                        )
                    )
                ),
                el(
                    'div',
                    { className: (props.className || '') + ' md-code-block-edit' },
                    el(
                        'div',
                        { className: 'code-header' },
                        el(
                            'span',
                            { className: 'code-title' },
                            el('span', { className: 'mdcb-editor-dots', 'aria-hidden': 'true' }),
                            el('span', null, headerLabel)
                        ),
                        el(
                            'span',
                            { className: 'code-meta' },
                            (language ? language.toUpperCase() : __('自动识别', 'markdown-code-block'))
                        )
                    ),
                    el(TextareaControl, {
                        value: content,
                        onChange: function (value) { setAttributes({ content: value }); },
                        rows: Math.min(24, Math.max(8, (content.match(/\n/g) || []).length + 2)),
                        placeholder: __('在这里输入或粘贴纯文本代码...', 'markdown-code-block')
                    })
                )
            );
        },

        save: function (props) {
            var attributes = props.attributes;
            var content = attributes.content || '';
            var language = attributes.language || '';
            var title = attributes.title || '';

            if (!content) {
                return null;
            }

            var preClass = 'wp-block-markdown-code code-container';
            var codeClass = language ? 'language-' + language : undefined;

            return el(
                'pre',
                {
                    className: preClass,
                    'data-language': language || undefined,
                    'data-title': title || undefined
                },
                el('code', { className: codeClass }, content)
            );
        }
    });
})(window.wp);
