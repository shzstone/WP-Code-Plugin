const { registerBlockType } = wp.blocks;
const { TextareaControl, SelectControl, TextControl, PanelBody, ToggleControl, Button, Placeholder } = wp.components;
const { InspectorControls, RichText, BlockControls } = wp.blockEditor;
const { Fragment } = wp.element;
const { __ } = wp.i18n;

// 注册自定义代码块
registerBlockType('markdown-code/code', {
    title: __('Markdown 代码块', 'markdown-code-block'),
    description: __('插入带有语法高亮的 Markdown 风格代码块', 'markdown-code-block'),
    icon: 'editor-code',
    category: 'formatting',
    keywords: [__('代码', 'markdown-code-block'), __('高亮', 'markdown-code-block'), __('编程', 'markdown-code-block')],

    attributes: {
        content: {
            type: 'string',
            source: 'html',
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

    edit: function(props) {
        const { attributes, setAttributes, className } = props;
        const { content, language, title, showLineNumbers, showCopyButton } = attributes;

        const languages = [
            { value: '', label: __('自动检测', 'markdown-code-block') },
            { value: 'html', label: 'HTML' },
            { value: 'css', label: 'CSS' },
            { value: 'javascript', label: 'JavaScript' },
            { value: 'js', label: 'JavaScript' },
            { value: 'php', label: 'PHP' },
            { value: 'python', label: 'Python' },
            { value: 'java', label: 'Java' },
            { value: 'sql', label: 'SQL' },
            { value: 'bash', label: 'Bash/Shell' },
            { value: 'shell', label: 'Shell' },
            { value: 'json', label: 'JSON' },
            { value: 'xml', label: 'XML' },
            { value: 'markdown', label: 'Markdown' },
            { value: 'c', label: 'C' },
            { value: 'cpp', label: 'C++' },
            { value: 'csharp', label: 'C#' },
            { value: 'ruby', label: 'Ruby' },
            { value: 'go', label: 'Go' },
            { value: 'typescript', label: 'TypeScript' },
            { value: 'swift', label: 'Swift' },
            { value: 'kotlin', label: 'Kotlin' },
            { value: 'rust', label: 'Rust' },
            { value: 'yaml', label: 'YAML' },
            { value: 'ini', label: 'INI' },
            { value: 'batch', label: 'Batch' },
            { value: 'powershell', label: 'PowerShell' }
        ];

        return (
            <Fragment>
                <InspectorControls>
                    <PanelBody title={__('代码块设置', 'markdown-code-block')} initialOpen={true}>
                        <SelectControl
                            label={__('编程语言', 'markdown-code-block')}
                            value={language}
                            options={languages}
                            onChange={(value) => setAttributes({ language: value })}
                        />
                        <TextControl
                            label={__('标题', 'markdown-code-block')}
                            value={title}
                            onChange={(value) => setAttributes({ title: value })}
                            help={__('可选，留空将显示语言名称', 'markdown-code-block')}
                        />
                        <ToggleControl
                            label={__('显示行号', 'markdown-code-block')}
                            checked={showLineNumbers}
                            onChange={(value) => setAttributes({ showLineNumbers: value })}
                        />
                        <ToggleControl
                            label={__('显示复制按钮', 'markdown-code-block')}
                            checked={showCopyButton}
                            onChange={(value) => setAttributes({ showCopyButton: value })}
                        />
                        <div style={{ marginTop: '20px' }}>
                            <Button
                                isSecondary
                                onClick={() => {
                                    if (window.confirm(__('确认要重置所有设置吗？', 'markdown-code-block'))) {
                                        setAttributes({
                                            content: '',
                                            language: '',
                                            title: '',
                                            showLineNumbers: false,
                                            showCopyButton: true
                                        });
                                    }
                                }}
                            >
                                {__('重置设置', 'markdown-code-block')}
                            </Button>
                        </div>
                    </PanelBody>
                </InspectorControls>

                <div className={className}>
                    {title ? (
                        <div className="code-header" style={{
                            background: '#24292e',
                            color: '#959da5',
                            padding: '8px 12px',
                            fontSize: '12px',
                            fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif',
                            borderRadius: '6px 6px 0 0',
                            borderBottom: '1px solid #444d56',
                            display: 'flex',
                            justifyContent: 'space-between',
                            alignItems: 'center'
                        }}>
                            <span style={{
                                fontWeight: 500,
                                display: 'flex',
                                alignItems: 'center',
                                gap: '8px'
                            }}>
                                <span style={{
                                    display: 'inline-block',
                                    width: '10px',
                                    height: '10px',
                                    borderRadius: '50%',
                                    background: '#f1c40f',
                                    boxShadow: '16px 0 0 #2ecc71, 32px 0 0 #e74c3c'
                                }}></span>
                                {title}
                            </span>
                            {showCopyButton && (
                                <button style={{
                                    background: '#444d56',
                                    color: '#fff',
                                    border: 'none',
                                    padding: '4px 12px',
                                    borderRadius: '4px',
                                    fontSize: '12px',
                                    cursor: 'pointer'
                                }}>
                                    {__('复制代码', 'markdown-code-block')}
                                </button>
                            )}
                        </div>
                    ) : (
                        <div className="code-header" style={{
                            background: '#24292e',
                            color: '#959da5',
                            padding: '8px 12px',
                            fontSize: '12px',
                            fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif',
                            borderRadius: '6px 6px 0 0',
                            borderBottom: '1px solid #444d56',
                            display: 'flex',
                            justifyContent: 'space-between',
                            alignItems: 'center'
                        }}>
                            <span style={{
                                fontWeight: 500,
                                display: 'flex',
                                alignItems: 'center',
                                gap: '8px'
                            }}>
                                <span style={{
                                    display: 'inline-block',
                                    width: '10px',
                                    height: '10px',
                                    borderRadius: '50%',
                                    background: '#f1c40f',
                                    boxShadow: '16px 0 0 #2ecc71, 32px 0 0 #e74c3c'
                                }}></span>
                                {language ? language.toUpperCase() : __('代码', 'markdown-code-block')}
                            </span>
                            {showCopyButton && (
                                <button style={{
                                    background: '#444d56',
                                    color: '#fff',
                                    border: 'none',
                                    padding: '4px 12px',
                                    borderRadius: '4px',
                                    fontSize: '12px',
                                    cursor: 'pointer'
                                }}>
                                    {__('复制代码', 'markdown-code-block')}
                                </button>
                            )}
                        </div>
                    )}

                    <TextareaControl
                        value={content}
                        onChange={(value) => setAttributes({ content: value })}
                        style={{
                            fontFamily: '"SFMono-Regular", Consolas, "Liberation Mono", Menlo, "Courier New", Courier, monospace',
                            fontSize: '13px',
                            lineHeight: '1.5',
                            background: '#f6f8fa',
                            border: '1px solid #e1e4e8',
                            borderRadius: title ? '0 0 6px 6px' : '6px',
                            borderTop: title ? 'none' : '1px solid #e1e4e8',
                            minHeight: '200px',
                            margin: 0,
                            width: '100%',
                            boxSizing: 'border-box',
                            resize: 'vertical',
                            padding: '16px',
                            color: '#24292e',
                            tabSize: 4
                        }}
                        placeholder={__('在这里输入你的代码...', 'markdown-code-block')}
                    />

                    {!content && (
                        <Placeholder
                            icon="editor-code"
                            label={__('Markdown 代码块', 'markdown-code-block')}
                            instructions={__('输入你的代码，或从剪贴板粘贴', 'markdown-code-block')}
                        >
                            <Button
                                isPrimary
                                onClick={() => {
                                    navigator.clipboard.readText().then(text => {
                                        setAttributes({ content: text });
                                    }).catch(err => {
                                        alert(__('无法读取剪贴板内容', 'markdown-code-block'));
                                    });
                                }}
                            >
                                {__('从剪贴板粘贴', 'markdown-code-block')}
                            </Button>
                        </Placeholder>
                    )}
                </div>
            </Fragment>
        );
    },

    save: function(props) {
        const { attributes } = props;
        const { content, language, title, showLineNumbers, showCopyButton } = attributes;

        if (!content) {
            return null;
        }

        let className = 'md-code-block';
        if (showLineNumbers) {
            className += ' line-numbers';
        }

        const headerTitle = title || (language ? language.toUpperCase() : __('代码', 'markdown-code-block'));

        return (
            <div className={className}>
                <div className="code-header">
                    <span className="code-title">
                        {headerTitle}
                    </span>
                    {showCopyButton && (
                        <button className="copy-code-btn" onClick="copyToClipboard(this)">
                            {__('复制代码', 'markdown-code-block')}
                        </button>
                    )}
                </div>
                <pre className={language ? 'code-container language-' + language : 'code-container'}>
                    <code>{content}</code>
                </pre>
            </div>
        );
    }
});

// 保留原生 core/code 块（禁止卸载，否则 React 渲染链断裂，编辑器报"此块包含意外或无效内容"）
// wp.blocks.unregisterBlockType('core/code'); // ← 已禁用，保持 WordPress 原生行为