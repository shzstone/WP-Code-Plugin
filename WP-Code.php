<?php
/**
 * Plugin Name: WP Code Plugin
 * Plugin URI: https://blog.cacca.cc/
 * Description: 替换 WordPress 编辑器的代码功能，使用 Markdown 风格的代码高亮
 * Version: 2.1.3
 * Author: Stone
 * License: GPL v2 or later
 * Text Domain: markdown-code-block
 */

if (!defined('ABSPATH')) {
    exit;
}

class Markdown_Code_Block {

    public function __construct() {
        add_action('init', array($this, 'init'));
        add_action('wp_enqueue_scripts', array($this, 'disable_default_code_block_styles'), 100);
        if (is_admin()) {
            new Markdown_Code_Block_Settings();
        }
    }

    public function init() {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('admin_footer', array($this, 'add_quicktags'));
        add_shortcode('code', array($this, 'code_shortcode'));
        add_filter('the_content', array($this, 'convert_code_tags'), 9);
        add_filter('render_block', array($this, 'filter_code_block_output'), 10, 2);
        add_filter('mce_buttons', array($this, 'add_tinymce_buttons'));
        add_filter('mce_external_plugins', array($this, 'add_tinymce_plugin'));
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_gutenberg_assets'));
    }

    /**
     * 核心渲染逻辑（供短代码和块过滤器共用，禁止递归调用 do_shortcode）
     *
     * @param string $code_content 原始纯文本代码（传入时已是解码状态）
     * @param string $lang         语言标识
     * @param string $title        显示标题
     * @return string               完整 HTML
     */
    private function render_markup($code_content, $lang = '', $title = '') {
        $code_content = htmlspecialchars($code_content, ENT_QUOTES, 'UTF-8');
        $code_content = trim($code_content);
        $display_title = !empty($title) ? $title : (!empty($lang) ? strtoupper($lang) : '代码');
        $options = get_option('md_code_block_settings', array());
        $show_line_numbers = !empty($options['show_line_numbers']);
        $show_copy_button = isset($options['show_copy_button']) ? $options['show_copy_button'] : true;
        $show_collapse_button = !empty($options['show_collapse_button']);
        $auto_collapse = !empty($options['auto_collapse']);
        $collapse_threshold = isset($options['collapse_threshold']) ? intval($options['collapse_threshold']) : 20;
        $wrap_default = true; // 默认换行
        $theme_mode = isset($options['theme_mode']) ? $options['theme_mode'] : 'auto';
        $block_class = 'md-code-block';
        if ($wrap_default) {
            $block_class .= ' wrap-enabled';
        }
        if ($show_line_numbers) {
            $block_class .= ' line-numbers';
        }

        if ($theme_mode === 'dark') {
            $block_class .= ' theme-dark';
        } elseif ($theme_mode === 'light') {
            $block_class .= ' theme-light';
        }

        $output = '<div class="' . esc_attr($block_class) . '" data-theme-mode="' . esc_attr($theme_mode) . '" data-auto-collapse="' . ($auto_collapse ? 'true' : 'false') . '" data-collapse-threshold="' . esc_attr($collapse_threshold) . '">';

        $output .= '<div class="code-header">';
        $output .= '<span class="code-title">' . esc_html($display_title) . '</span>';
        $output .= '<span class="code-controls">';
        $output .= '<button class="toggle-btn wrap-toggle active">换行</button>';
        $output .= '<button class="toggle-btn line-toggle' . ($show_line_numbers ? ' active' : '') . '">行号</button>';
        if ($show_copy_button) {
            $output .= '<button class="copy-code-btn">复制</button>';
        }
        if ($show_collapse_button) {
            $output .= '<button class="collapse-code-btn">−</button>';
        }
        $output .= '</span>';
        $output .= '</div>';

        $lang_class = !empty($lang) ? ' language-' . sanitize_html_class($lang) : '';
        $output .= '<pre class="code-container">';
        $output .= '<code' . $lang_class . '>' . $code_content . '</code>';
        $output .= '</pre></div>';

        return $output;
    }

    /**
     * 短代码处理函数（直接调用 render_markup，禁止递归）
     */
    public function code_shortcode($atts, $content = null) {
        $atts = shortcode_atts(array(
            'lang'  => '',
            'title' => '',
            'line'  => '',
        ), $atts, 'code');

        return $this->render_markup($content, $atts['lang'], $atts['title']);
    }

    /**
     * 自动转换 <代码> 标签和 WordPress 默认代码块
     * 关键：strpos 预设防 CPU 空转；保留 (.*?) 支持代码内含 < 字符
     */
    public function convert_code_tags($content) {
        if (strpos($content, '<代码') !== false) {
            $content = preg_replace_callback(
                '/<代码(?:\s+lang=["\']([^"\']*)["\'])?\s*>(.*?)<\/代码>/is',
                function($m) {
                    $lang = !empty($m[1]) ? $m[1] : '';
                    return $this->render_markup(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'), $lang);
                },
                $content
            );
        }

        if (strpos($content, 'wp-block-code') !== false) {
            $content = preg_replace_callback(
                '/<pre[^>]*class="[^"]*wp-block-code[^"]*"[^>]*><code[^>]*>(.*?)<\/code><\/pre>/is',
                function($m) {
                    return $this->render_markup(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
                },
                $content
            );
        }

        return $content;
    }

    /**
     * 过滤 Gutenberg 代码块输出
     * 关键：直接调用 render_markup()，禁止递归 do_shortcode
     */
    public function filter_code_block_output($block_content, $block) {
        if ($block['blockName'] === 'core/code') {
            $lang = !empty($block['attrs']['language']) ? $block['attrs']['language'] : '';
            if (preg_match('/<code[^>]*>(.*?)<\/code>/is', $block_content, $matches)) {
                return $this->render_markup(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), $lang);
            }
        }
        return $block_content;
    }

    /**
     * 前端样式和脚本
     */
    public function enqueue_frontend_assets() {
        $css_url  = plugin_dir_url(__FILE__)  . 'assets/css/';
        $css_path = plugin_dir_path(__FILE__) . 'assets/css/';

        if (file_exists($css_path . 'prism.css')) {
            wp_enqueue_style('prism-css', $css_url . 'prism.css', array(), '2.1.3');
        }

        wp_enqueue_style(
            'md-code-block-style',
            plugin_dir_url(__FILE__) . 'assets/css/md-code-block.css',
            array('prism-css'),
            '2.1.3'
        );

        $this->add_dynamic_theme_styles();
        $this->maybe_enqueue_prism();

        wp_enqueue_script(
            'md-code-block-script',
            plugin_dir_url(__FILE__) . 'assets/js/md-code-block.js',
            array('prism'),
            '2.1.3',
            true
        );

        $options = get_option('md_code_block_settings', array());
        wp_localize_script('md-code-block-script', 'MDCodeBlockSettings', array(
            'showLineNumbers'  => !empty($options['show_line_numbers']),
            'showCopyButton'   => !empty($options['show_copy_button']),
            'showCollapseButton' => !empty($options['show_collapse_button']),
            'wrapDefault'      => true,
            'autoCollapse'     => isset($options['auto_collapse']) ? (bool) $options['auto_collapse'] : false,
            'collapseThreshold' => isset($options['collapse_threshold']) ? (int) $options['collapse_threshold'] : 20,
        ));
    }

    /**
     * 添加动态主题样式
     */
    private function add_dynamic_theme_styles() {
        $options = get_option('md_code_block_settings', array());
        $theme_mode = isset($options['theme_mode']) ? $options['theme_mode'] : 'auto';

        if ($theme_mode === 'dark') {
            wp_add_inline_style('md-code-block-style', '
                .md-code-block.theme-dark,
                .md-code-block[data-theme-mode="dark"] {
                    border-color: #30363d;
                    background: #161b22;
                }
                .md-code-block.theme-dark .code-container,
                .md-code-block[data-theme-mode="dark"] .code-container {
                    background: #0d1117;
                    color: #c9d1d9;
                }
                .md-code-block.theme-dark .code-header,
                .md-code-block[data-theme-mode="dark"] .code-header {
                    background: #21262d;
                    border-color: #30363d;
                    color: #8b949e;
                }
                .md-code-block.theme-dark .code-title,
                .md-code-block[data-theme-mode="dark"] .code-title { color: #8b949e; }
                .md-code-block.theme-dark .toggle-btn,
                .md-code-block[data-theme-mode="dark"] .toggle-btn { color: #8b949e; }
                .md-code-block.theme-dark .toggle-btn:hover,
                .md-code-block[data-theme-mode="dark"] .toggle-btn:hover { background: rgba(255,255,255,0.08); color: #c9d1d9; }
                .md-code-block.theme-dark .toggle-btn.active,
                .md-code-block[data-theme-mode="dark"] .toggle-btn.active { background: rgba(255,255,255,0.12); color: #c9d1d9; }
                .md-code-block.theme-dark .copy-code-btn,
                .md-code-block[data-theme-mode="dark"] .copy-code-btn { color: #8b949e; }
                .md-code-block.theme-dark .copy-code-btn:hover,
                .md-code-block[data-theme-mode="dark"] .copy-code-btn:hover { background: rgba(255,255,255,0.08); color: #c9d1d9; }
                .md-code-block.theme-dark .copy-code-btn.copied,
                .md-code-block[data-theme-mode="dark"] .copy-code-btn.copied { color: #7ee787; }
                .md-code-block.theme-dark .collapse-code-btn,
                .md-code-block[data-theme-mode="dark"] .collapse-code-btn { color: #8b949e; }
                .md-code-block.theme-dark .collapse-code-btn:hover,
                .md-code-block[data-theme-mode="dark"] .collapse-code-btn:hover { background: rgba(255,255,255,0.08); color: #c9d1d9; }

                /* 深色行号 */
                .md-code-block.theme-dark.line-numbers .line-numbers-rows,
                .md-code-block[data-theme-mode="dark"].line-numbers .line-numbers-rows {
                    color: #484f58;
                    background: rgba(255,255,255,0.03);
                    border-right-color: rgba(255,255,255,0.08);
                }

                /* 深色语法高亮 */
                .md-code-block.theme-dark .code-container code[class*="language-"],
                .md-code-block.theme-dark .code-container pre[class*="language-"],
                .md-code-block[data-theme-mode="dark"] .code-container code[class*="language-"],
                .md-code-block[data-theme-mode="dark"] .code-container pre[class*="language-"] { color: #c9d1d9; }
                .md-code-block.theme-dark .code-container .token.comment,
                .md-code-block.theme-dark .code-container .token.prolog,
                .md-code-block.theme-dark .code-container .token.doctype,
                .md-code-block.theme-dark .code-container .token.cdata,
                .md-code-block[data-theme-mode="dark"] .code-container .token.comment,
                .md-code-block[data-theme-mode="dark"] .code-container .token.prolog,
                .md-code-block[data-theme-mode="dark"] .code-container .token.doctype,
                .md-code-block[data-theme-mode="dark"] .code-container .token.cdata { color: #8b949e; }
                .md-code-block.theme-dark .code-container .token.punctuation,
                .md-code-block[data-theme-mode="dark"] .code-container .token.punctuation { color: #c9d1d9; }
                .md-code-block.theme-dark .code-container .token.property,
                .md-code-block.theme-dark .code-container .token.tag,
                .md-code-block.theme-dark .code-container .token.boolean,
                .md-code-block.theme-dark .code-container .token.number,
                .md-code-block.theme-dark .code-container .token.constant,
                .md-code-block.theme-dark .code-container .token.symbol,
                .md-code-block[data-theme-mode="dark"] .code-container .token.property,
                .md-code-block[data-theme-mode="dark"] .code-container .token.tag,
                .md-code-block[data-theme-mode="dark"] .code-container .token.boolean,
                .md-code-block[data-theme-mode="dark"] .code-container .token.number,
                .md-code-block[data-theme-mode="dark"] .code-container .token.constant,
                .md-code-block[data-theme-mode="dark"] .code-container .token.symbol { color: #79c0ff; }
                .md-code-block.theme-dark .code-container .token.selector,
                .md-code-block.theme-dark .code-container .token.attr-name,
                .md-code-block.theme-dark .code-container .token.string,
                .md-code-block.theme-dark .code-container .token.char,
                .md-code-block.theme-dark .code-container .token.builtin,
                .md-code-block[data-theme-mode="dark"] .code-container .token.selector,
                .md-code-block[data-theme-mode="dark"] .code-container .token.attr-name,
                .md-code-block[data-theme-mode="dark"] .code-container .token.string,
                .md-code-block[data-theme-mode="dark"] .code-container .token.char,
                .md-code-block[data-theme-mode="dark"] .code-container .token.builtin { color: #a5d6ff; }
                .md-code-block.theme-dark .code-container .token.operator,
                .md-code-block.theme-dark .code-container .token.entity,
                .md-code-block.theme-dark .code-container .token.url,
                .md-code-block[data-theme-mode="dark"] .code-container .token.operator,
                .md-code-block[data-theme-mode="dark"] .code-container .token.entity,
                .md-code-block[data-theme-mode="dark"] .code-container .token.url { color: #ff7b72; }
                .md-code-block.theme-dark .code-container .token.atrule,
                .md-code-block.theme-dark .code-container .token.attr-value,
                .md-code-block.theme-dark .code-container .token.keyword,
                .md-code-block[data-theme-mode="dark"] .code-container .token.atrule,
                .md-code-block[data-theme-mode="dark"] .code-container .token.attr-value,
                .md-code-block[data-theme-mode="dark"] .code-container .token.keyword { color: #ff7b72; }
                .md-code-block.theme-dark .code-container .token.function,
                .md-code-block.theme-dark .code-container .token.function-name,
                .md-code-block[data-theme-mode="dark"] .code-container .token.function,
                .md-code-block[data-theme-mode="dark"] .code-container .token.function-name { color: #d2a8ff; }
                .md-code-block.theme-dark .code-container .token.regex,
                .md-code-block.theme-dark .code-container .token.important,
                .md-code-block[data-theme-mode="dark"] .code-container .token.regex,
                .md-code-block[data-theme-mode="dark"] .code-container .token.important { color: #ffa657; }
            ');
        } elseif ($theme_mode === 'light') {
            wp_add_inline_style('md-code-block-style', '
                .md-code-block.theme-light,
                .md-code-block[data-theme-mode="light"] {
                    border-color: #e1e4e8;
                    background: #f6f8fa;
                }
                .md-code-block.theme-light .code-container,
                .md-code-block[data-theme-mode="light"] .code-container {
                    background: #ffffff;
                    color: #24292e;
                }
                .md-code-block.theme-light .code-header,
                .md-code-block[data-theme-mode="light"] .code-header {
                    background: #f8f8f8;
                    border-color: #e8e8e8;
                    color: #666;
                }
                .md-code-block.theme-light .code-title,
                .md-code-block[data-theme-mode="light"] .code-title { color: #666; }
                .md-code-block.theme-light .toggle-btn,
                .md-code-block[data-theme-mode="light"] .toggle-btn { color: #888; }
                .md-code-block.theme-light .toggle-btn:hover,
                .md-code-block[data-theme-mode="light"] .toggle-btn:hover { background: rgba(0,0,0,0.05); color: #333; }
                .md-code-block.theme-light .toggle-btn.active,
                .md-code-block[data-theme-mode="light"] .toggle-btn.active { background: rgba(0,0,0,0.08); color: #333; }
                .md-code-block.theme-light .copy-code-btn,
                .md-code-block[data-theme-mode="light"] .copy-code-btn { color: #666; }
                .md-code-block.theme-light .copy-code-btn:hover,
                .md-code-block[data-theme-mode="light"] .copy-code-btn:hover { background: rgba(0,0,0,0.05); color: #333; }
                .md-code-block.theme-light .copy-code-btn.copied,
                .md-code-block[data-theme-mode="light"] .copy-code-btn.copied { color: #22863a; }
                .md-code-block.theme-light .collapse-code-btn,
                .md-code-block[data-theme-mode="light"] .collapse-code-btn { color: #666; }
                .md-code-block.theme-light .collapse-code-btn:hover,
                .md-code-block[data-theme-mode="light"] .collapse-code-btn:hover { background: rgba(0,0,0,0.05); color: #333; }

                /* 浅色行号 */
                .md-code-block.theme-light.line-numbers .line-numbers-rows,
                .md-code-block[data-theme-mode="light"].line-numbers .line-numbers-rows {
                    color: #999;
                    background: rgba(0,0,0,0.03);
                    border-right-color: rgba(0,0,0,0.06);
                }

                /* 浅色语法高亮 */
                .md-code-block.theme-light .code-container .token.comment,
                .md-code-block.theme-light .code-container .token.prolog,
                .md-code-block.theme-light .code-container .token.doctype,
                .md-code-block.theme-light .code-container .token.cdata,
                .md-code-block[data-theme-mode="light"] .code-container .token.comment,
                .md-code-block[data-theme-mode="light"] .code-container .token.prolog,
                .md-code-block[data-theme-mode="light"] .code-container .token.doctype,
                .md-code-block[data-theme-mode="light"] .code-container .token.cdata { color: #6a737d; }
                .md-code-block.theme-light .code-container .token.punctuation,
                .md-code-block[data-theme-mode="light"] .code-container .token.punctuation { color: #24292e; }
                .md-code-block.theme-light .code-container .token.property,
                .md-code-block.theme-light .code-container .token.tag,
                .md-code-block.theme-light .code-container .token.boolean,
                .md-code-block.theme-light .code-container .token.number,
                .md-code-block.theme-light .code-container .token.constant,
                .md-code-block.theme-light .code-container .token.symbol,
                .md-code-block[data-theme-mode="light"] .code-container .token.property,
                .md-code-block[data-theme-mode="light"] .code-container .token.tag,
                .md-code-block[data-theme-mode="light"] .code-container .token.boolean,
                .md-code-block[data-theme-mode="light"] .code-container .token.number,
                .md-code-block[data-theme-mode="light"] .code-container .token.constant,
                .md-code-block[data-theme-mode="light"] .code-container .token.symbol { color: #005cc5; }
                .md-code-block.theme-light .code-container .token.selector,
                .md-code-block.theme-light .code-container .token.attr-name,
                .md-code-block.theme-light .code-container .token.string,
                .md-code-block.theme-light .code-container .token.char,
                .md-code-block.theme-light .code-container .token.builtin,
                .md-code-block[data-theme-mode="light"] .code-container .token.selector,
                .md-code-block[data-theme-mode="light"] .code-container .token.attr-name,
                .md-code-block[data-theme-mode="light"] .code-container .token.string,
                .md-code-block[data-theme-mode="light"] .code-container .token.char,
                .md-code-block[data-theme-mode="light"] .code-container .token.builtin { color: #032f62; }
                .md-code-block.theme-light .code-container .token.operator,
                .md-code-block.theme-light .code-container .token.entity,
                .md-code-block.theme-light .code-container .token.url,
                .md-code-block[data-theme-mode="light"] .code-container .token.operator,
                .md-code-block[data-theme-mode="light"] .code-container .token.entity,
                .md-code-block[data-theme-mode="light"] .code-container .token.url { color: #d73a49; }
                .md-code-block.theme-light .code-container .token.atrule,
                .md-code-block.theme-light .code-container .token.attr-value,
                .md-code-block.theme-light .code-container .token.keyword,
                .md-code-block[data-theme-mode="light"] .code-container .token.atrule,
                .md-code-block[data-theme-mode="light"] .code-container .token.attr-value,
                .md-code-block[data-theme-mode="light"] .code-container .token.keyword { color: #d73a49; }
                .md-code-block.theme-light .code-container .token.function,
                .md-code-block.theme-light .code-container .token.function-name,
                .md-code-block[data-theme-mode="light"] .code-container .token.function,
                .md-code-block[data-theme-mode="light"] .code-container .token.function-name { color: #6f42c1; }
                .md-code-block.theme-light .code-container .token.regex,
                .md-code-block.theme-light .code-container .token.important,
                .md-code-block[data-theme-mode="light"] .code-container .token.regex,
                .md-code-block[data-theme-mode="light"] .code-container .token.important { color: #e36209; }
            ');
        } else {
            wp_add_inline_style('md-code-block-style', '
                .md-code-block.theme-auto,
                .md-code-block[data-theme-mode="auto"] {
                    border-color: #e1e4e8;
                    background: #f6f8fa;
                }
                .md-code-block.theme-auto .code-container,
                .md-code-block[data-theme-mode="auto"] .code-container {
                    background: #ffffff;
                    color: #24292e;
                }
                .md-code-block.theme-auto .code-header,
                .md-code-block[data-theme-mode="auto"] .code-header {
                    background: #f8f8f8;
                    border-color: #e8e8e8;
                    color: #666;
                }
                .md-code-block.theme-auto .code-title,
                .md-code-block[data-theme-mode="auto"] .code-title { color: #666; }
                .md-code-block.theme-auto .toggle-btn,
                .md-code-block[data-theme-mode="auto"] .toggle-btn { color: #888; }
                .md-code-block.theme-auto .toggle-btn:hover,
                .md-code-block[data-theme-mode="auto"] .toggle-btn:hover { background: rgba(0,0,0,0.05); color: #333; }
                .md-code-block.theme-auto .toggle-btn.active,
                .md-code-block[data-theme-mode="auto"] .toggle-btn.active { background: rgba(0,0,0,0.08); color: #333; }
                .md-code-block.theme-auto .copy-code-btn,
                .md-code-block[data-theme-mode="auto"] .copy-code-btn { color: #666; }
                .md-code-block.theme-auto .copy-code-btn:hover,
                .md-code-block[data-theme-mode="auto"] .copy-code-btn:hover { background: rgba(0,0,0,0.05); color: #333; }
                .md-code-block.theme-auto .copy-code-btn.copied,
                .md-code-block[data-theme-mode="auto"] .copy-code-btn.copied { color: #22863a; }
                .md-code-block.theme-auto .collapse-code-btn,
                .md-code-block[data-theme-mode="auto"] .collapse-code-btn { color: #666; }
                .md-code-block.theme-auto .collapse-code-btn:hover,
                .md-code-block[data-theme-mode="auto"] .collapse-code-btn:hover { background: rgba(0,0,0,0.05); color: #333; }

                /* 自动模式行号 */
                .md-code-block.theme-auto.line-numbers .line-numbers-rows,
                .md-code-block[data-theme-mode="auto"].line-numbers .line-numbers-rows {
                    color: #999;
                    background: rgba(0,0,0,0.03);
                    border-right-color: rgba(0,0,0,0.06);
                }

                /* 自动模式语法高亮 */
                .md-code-block.theme-auto .code-container .token.comment,
                .md-code-block.theme-auto .code-container .token.prolog,
                .md-code-block.theme-auto .code-container .token.doctype,
                .md-code-block.theme-auto .code-container .token.cdata,
                .md-code-block[data-theme-mode="auto"] .code-container .token.comment,
                .md-code-block[data-theme-mode="auto"] .code-container .token.prolog,
                .md-code-block[data-theme-mode="auto"] .code-container .token.doctype,
                .md-code-block[data-theme-mode="auto"] .code-container .token.cdata { color: #6a737d; }
                .md-code-block.theme-auto .code-container .token.punctuation,
                .md-code-block[data-theme-mode="auto"] .code-container .token.punctuation { color: #24292e; }
                .md-code-block.theme-auto .code-container .token.property,
                .md-code-block.theme-mode="auto"] .code-container .token.tag,
                .md-code-block.theme-auto .code-container .token.boolean,
                .md-code-block.theme-auto .code-container .token.number,
                .md-code-block.theme-auto .code-container .token.constant,
                .md-code-block.theme-auto .code-container .token.symbol,
                .md-code-block[data-theme-mode="auto"] .code-container .token.property,
                .md-code-block[data-theme-mode="auto"] .code-container .token.tag,
                .md-code-block[data-theme-mode="auto"] .code-container .token.boolean,
                .md-code-block[data-theme-mode="auto"] .code-container .token.number,
                .md-code-block[data-theme-mode="auto"] .code-container .token.constant,
                .md-code-block[data-theme-mode="auto"] .code-container .token.symbol { color: #005cc5; }
                .md-code-block.theme-auto .code-container .token.selector,
                .md-code-block.theme-auto .code-container .token.attr-name,
                .md-code-block.theme-auto .code-container .token.string,
                .md-code-block.theme-auto .code-container .token.char,
                .md-code-block.theme-auto .code-container .token.builtin,
                .md-code-block[data-theme-mode="auto"] .code-container .token.selector,
                .md-code-block[data-theme-mode="auto"] .code-container .token.attr-name,
                .md-code-block[data-theme-mode="auto"] .code-container .token.string,
                .md-code-block[data-theme-mode="auto"] .code-container .token.char,
                .md-code-block[data-theme-mode="auto"] .code-container .token.builtin { color: #032f62; }
                .md-code-block.theme-auto .code-container .token.operator,
                .md-code-block.theme-auto .code-container .token.entity,
                .md-code-block.theme-auto .code-container .token.url,
                .md-code-block[data-theme-mode="auto"] .code-container .token.operator,
                .md-code-block[data-theme-mode="auto"] .code-container .token.entity,
                .md-code-block[data-theme-mode="auto"] .code-container .token.url { color: #d73a49; }
                .md-code-block.theme-auto .code-container .token.atrule,
                .md-code-block.theme-auto .code-container .token.attr-value,
                .md-code-block.theme-auto .code-container .token.keyword,
                .md-code-block[data-theme-mode="auto"] .code-container .token.atrule,
                .md-code-block[data-theme-mode="auto"] .code-container .token.attr-value,
                .md-code-block[data-theme-mode="auto"] .code-container .token.keyword { color: #d73a49; }
                .md-code-block.theme-auto .code-container .token.function,
                .md-code-block.theme-auto .code-container .token.function-name,
                .md-code-block[data-theme-mode="auto"] .code-container .token.function,
                .md-code-block[data-theme-mode="auto"] .code-container .token.function-name { color: #6f42c1; }
                .md-code-block.theme-auto .code-container .token.regex,
                .md-code-block.theme-auto .code-container .token.important,
                .md-code-block[data-theme-mode="auto"] .code-container .token.regex,
                .md-code-block[data-theme-mode="auto"] .code-container .token.important { color: #e36209; }
            ');
        }
    }

    /**
     * 加载 Prism.js
     */
    private function maybe_enqueue_prism() {
        $js_url  = plugin_dir_url(__FILE__)  . 'assets/js/';
        $js_path = plugin_dir_path(__FILE__) . 'assets/js/';

        if (file_exists($js_path . 'prism.js')) {
            wp_enqueue_script('prism', $js_url . 'prism.js', array(), '2.1.3', true);
        }
    }

    /**
     * 禁用 WordPress 默认代码块样式
     */
    public function disable_default_code_block_styles() {
        wp_dequeue_style('wp-block-code');

        if (!wp_style_is('md-code-block-style', 'enqueued')) {
            wp_add_inline_style('md-code-block-style', '
                .wp-block-code:not(.md-code-block) {
                    border-radius: 6px;
                    overflow: hidden;
                    margin: 1.5em 0;
                    position: relative;
                    border: 1px solid #e1e4e8;
                }

                .wp-block-code:not(.md-code-block) pre {
                    margin: 0 !important;
                    padding: 16px !important;
                    overflow: auto;
                    background: #f6f8fa !important;
                    font-family: "SFMono-Regular", Consolas, "Liberation Mono", Menlo, Courier, monospace;
                    font-size: 13px;
                    line-height: 1.5;
                }

                .wp-block-code:not(.md-code-block)::before {
                    content: "代码";
                    position: absolute;
                    top: 0;
                    right: 0;
                    background: #24292e;
                    color: #959da5;
                    font-size: 12px;
                    padding: 4px 12px;
                    border-bottom-left-radius: 4px;
                    z-index: 1;
                }
            ');
        }
    }

    /**
     * 后台编辑器样式
     */
    public function enqueue_admin_assets($hook) {
        if ($hook == 'post.php' || $hook == 'post-new.php') {
            wp_enqueue_style(
                'md-code-block-admin',
                plugin_dir_url(__FILE__) . 'assets/css/admin-editor.css',
                array(),
                '2.1.3'
            );
        }
    }

    /**
     * Gutenberg 编辑器支持
     */
    public function enqueue_gutenberg_assets() {
        wp_enqueue_script(
            'md-code-block-gutenberg',
            plugin_dir_url(__FILE__) . 'assets/js/gutenberg-block.js',
            array('wp-blocks', 'wp-element', 'wp-editor', 'wp-compose', 'wp-data'),
            '2.1.3',
            true
        );

        wp_enqueue_style(
            'md-code-block-gutenberg-style',
            plugin_dir_url(__FILE__) . 'assets/css/gutenberg-block.css',
            array(),
            '2.1.3'
        );
    }

    /**
     * 为经典编辑器添加快捷标签
     */
    public function add_quicktags() {
        if (wp_script_is('quicktags')) {
            ?>
            <script type="text/javascript">
            QTags.addButton('md_code', '代码', '[code lang=""]', '[/code]', '', '插入代码块', 100);
            QTags.addButton('md_code_php', 'PHP', '[code lang="php"]', '[/code]', '', '插入PHP代码', 101);
            QTags.addButton('md_code_js', 'JavaScript', '[code lang="javascript"]', '[/code]', '', '插入JS代码', 102);
            QTags.addButton('md_code_css', 'CSS', '[code lang="css"]', '[/code]', '', '插入CSS代码', 103);
            QTags.addButton('md_code_html', 'HTML', '[code lang="html"]', '[/code]', '', '插入HTML代码', 104);
            QTags.addButton('md_code_bash', 'Shell', '[code lang="bash"]', '[/code]', '', '插入Shell代码', 105);
            </script>
            <?php
        }
    }

    /**
     * 添加 TinyMCE 按钮
     */
    public function add_tinymce_buttons($buttons) {
        array_push($buttons, 'md_code_button');
        return $buttons;
    }

    /**
     * 注册 TinyMCE 插件
     */
    public function add_tinymce_plugin($plugin_array) {
        $plugin_array['md_code_plugin'] = plugin_dir_url(__FILE__) . 'assets/js/tinymce-plugin.js';
        return $plugin_array;
    }
}

/**
 * 插件设置页面
 */
class Markdown_Code_Block_Settings {

    public function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_settings_link'));
    }

    /**
     * 添加设置页面
     */
    public function add_settings_page() {
        add_options_page(
            'Markdown 代码块设置',
            '代码块设置',
            'manage_options',
            'md-code-block-settings',
            array($this, 'render_settings_page')
        );
    }

    /**
     * 渲染设置页面
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1>Markdown 代码块设置</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('md_code_block_settings_group');
                do_settings_sections('md_code_block_settings');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * 注册设置
     */
    public function register_settings() {
        register_setting('md_code_block_settings_group', 'md_code_block_settings', array($this, 'sanitize_settings'));

        add_settings_section(
            'md_code_block_general',
            '常规设置',
            array($this, 'general_section_callback'),
            'md_code_block_settings'
        );

        add_settings_section(
            'md_code_block_display',
            '显示设置',
            array($this, 'display_section_callback'),
            'md_code_block_settings'
        );

        $this->add_settings_fields();
    }

    /**
     * 添加设置字段
     */
    private function add_settings_fields() {
        add_settings_field(
            'default_language',
            '默认编程语言',
            array($this, 'default_language_callback'),
            'md_code_block_settings',
            'md_code_block_general'
        );

        add_settings_field(
            'theme_mode',
            '主题模式',
            array($this, 'theme_mode_callback'),
            'md_code_block_settings',
            'md_code_block_general'
        );

        add_settings_field(
            'show_line_numbers',
            '显示行号',
            array($this, 'show_line_numbers_callback'),
            'md_code_block_settings',
            'md_code_block_display'
        );

        add_settings_field(
            'show_copy_button',
            '显示复制按钮',
            array($this, 'show_copy_button_callback'),
            'md_code_block_settings',
            'md_code_block_display'
        );

        add_settings_field(
            'show_collapse_button',
            '显示折叠按钮',
            array($this, 'show_collapse_button_callback'),
            'md_code_block_settings',
            'md_code_block_display'
        );

        add_settings_field(
            'auto_collapse',
            '自动折叠长代码',
            array($this, 'auto_collapse_callback'),
            'md_code_block_settings',
            'md_code_block_display'
        );

        add_settings_field(
            'collapse_threshold',
            '折叠阈值（行数）',
            array($this, 'collapse_threshold_callback'),
            'md_code_block_settings',
            'md_code_block_display'
        );
    }

    /**
     * 常规设置部分说明
     */
    public function general_section_callback() {
        echo '<p>配置代码块的基本行为。</p>';
    }

    /**
     * 显示设置部分说明
     */
    public function display_section_callback() {
        echo '<p>配置代码块的显示选项。</p>';
    }

    /**
     * 默认语言设置字段
     */
    public function default_language_callback() {
        $options = get_option('md_code_block_settings');
        $value = isset($options['default_language']) ? $options['default_language'] : '';
        ?>
        <input type="text"
               name="md_code_block_settings[default_language]"
               value="<?php echo esc_attr($value); ?>"
               class="regular-text"
               placeholder="例如：php, javascript, html" />
        <p class="description">留空则自动检测，或输入默认语言标识符。</p>
        <?php
    }

    /**
     * 主题模式设置字段
     */
    public function theme_mode_callback() {
        $options = get_option('md_code_block_settings');
        $value = isset($options['theme_mode']) ? $options['theme_mode'] : 'auto';
        ?>
        <select name="md_code_block_settings[theme_mode]">
            <option value="auto" <?php selected($value, 'auto'); ?>>自动（跟随系统）</option>
            <option value="light" <?php selected($value, 'light'); ?>>浅色模式</option>
            <option value="dark" <?php selected($value, 'dark'); ?>>深色模式</option>
        </select>
        <?php
    }

    /**
     * 显示行号设置字段
     */
    public function show_line_numbers_callback() {
        $options = get_option('md_code_block_settings');
        $checked = isset($options['show_line_numbers']) ? $options['show_line_numbers'] : false;
        ?>
        <label>
            <input type="checkbox"
                   name="md_code_block_settings[show_line_numbers]"
                   value="1"
                   <?php checked(1, $checked); ?> />
            在代码块中显示行号
        </label>
        <?php
    }

    /**
     * 显示复制按钮设置字段
     */
    public function show_copy_button_callback() {
        $options = get_option('md_code_block_settings');
        $checked = isset($options['show_copy_button']) ? $options['show_copy_button'] : true;
        ?>
        <label>
            <input type="checkbox"
                   name="md_code_block_settings[show_copy_button]"
                   value="1"
                   <?php checked(1, $checked); ?> />
            在代码块中显示复制按钮
        </label>
        <?php
    }

    /**
     * 显示折叠按钮设置字段
     */
    public function show_collapse_button_callback() {
        $options = get_option('md_code_block_settings');
        $checked = isset($options['show_collapse_button']) ? $options['show_collapse_button'] : false;
        ?>
        <label>
            <input type="checkbox"
                   name="md_code_block_settings[show_collapse_button]"
                   value="1"
                   <?php checked(1, $checked); ?> />
            在代码块中显示折叠按钮
        </label>
        <?php
    }

    /**
     * 自动折叠长代码设置字段
     */
    public function auto_collapse_callback() {
        $options = get_option('md_code_block_settings');
        $checked = isset($options['auto_collapse']) ? $options['auto_collapse'] : false;
        ?>
        <label>
            <input type="checkbox"
                   name="md_code_block_settings[auto_collapse]"
                   value="1"
                   <?php checked(1, $checked); ?> />
            自动折叠超过阈值的代码块
        </label>
        <?php
    }

    /**
     * 折叠阈值设置字段
     */
    public function collapse_threshold_callback() {
        $options = get_option('md_code_block_settings');
        $value = isset($options['collapse_threshold']) ? $options['collapse_threshold'] : 20;
        ?>
        <input type="number"
               name="md_code_block_settings[collapse_threshold]"
               value="<?php echo esc_attr($value); ?>"
               min="5"
               max="100"
               step="1"
               class="small-text" />
        <p class="description">超过指定行数的代码块将自动折叠。</p>
        <?php
    }

    /**
     * 清理设置数据
     */
    public function sanitize_settings($input) {
        $sanitized = array();

        if (isset($input['default_language'])) {
            $sanitized['default_language'] = sanitize_text_field($input['default_language']);
        }

        if (isset($input['theme_mode'])) {
            $allowed_modes = array('auto', 'light', 'dark');
            $sanitized['theme_mode'] = in_array($input['theme_mode'], $allowed_modes) ? $input['theme_mode'] : 'auto';
        }

        $checkboxes = array(
            'show_line_numbers',
            'show_copy_button',
            'show_collapse_button',
            'auto_collapse'
        );

        foreach ($checkboxes as $checkbox) {
            $sanitized[$checkbox] = isset($input[$checkbox]) ? 1 : 0;
        }

        if (isset($input['collapse_threshold'])) {
            $threshold = intval($input['collapse_threshold']);
            $sanitized['collapse_threshold'] = max(5, min(100, $threshold));
        }

        return $sanitized;
    }

    /**
     * 在插件列表中添加设置链接
     */
    public function add_settings_link($links) {
        $settings_link = '<a href="' . admin_url('options-general.php?page=md-code-block-settings') . '">设置</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
}

new Markdown_Code_Block();

register_activation_hook(__FILE__, 'md_code_block_activate');
function md_code_block_activate() {
    $assets_dir = plugin_dir_path(__FILE__) . 'assets';
    $sub_dirs = array('css', 'js');

    foreach ($sub_dirs as $dir) {
        $path = $assets_dir . '/' . $dir;
        if (!file_exists($path)) {
            wp_mkdir_p($path);
        }
    }

    update_option('md_code_block_version', '1.0.3');
}
?>