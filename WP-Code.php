<?php
/**
 * Plugin Name: WP Code Plugin
 * Plugin URI: https://blog.cacca.cc/
 * Description: 替换 WordPress 编辑器的代码功能，提供高性能、现代美观的 Markdown 风格代码高亮与交互体验
 * Version: 2.4.2
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Stone
 * License: GPL v2 or later
 * Text Domain: markdown-code-block
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * 核心代码块渲染与资源管理类
 */
class Markdown_Code_Block {

    const VERSION     = '2.4.2';
    const OPTION_NAME = 'md_code_block_settings';

    /** @var self|null */
    private static $instance = null;

    /** @var string */
    private $plugin_url;

    /** @var string */
    private $plugin_path;

    /** @var array|null 请求级配置缓存 */
    private $options = null;

    /** @var bool 前端资源是否已入队 */
    private $assets_enqueued = false;

    /** @var bool 前端资源是否已注册 */
    private $assets_registered = false;

    /** @var int 代码块自增 ID（用于 aria-controls） */
    private $block_counter = 0;

    /** @var int 占位符自增序号 */
    private $placeholder_seq = 0;

    /** @var array 临时内容保护占位符映射 */
    private $placeholders = array();

    /** @var array 文件存在性与版本号缓存 */
    private $asset_cache = array();

    /**
     * 获取单例实例
     */
    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * 获取默认配置（全插件唯一真实来源）
     */
    public static function get_defaults() {
        $defaults = array(
            'default_language'     => '',
            'theme_mode'           => 'auto',
            'color_scheme'         => 'github',
            'wrap_default'         => 1,
            'show_mac_dots'        => 1,
            'font_size'            => 14,
            'max_height'           => 0,
            'show_line_numbers'    => 0,
            'show_copy_button'     => 1,
            'show_collapse_button' => 0,
            'auto_collapse'        => 0,
            'collapse_threshold'   => 20,
            'lazy_load'            => 1,
            'enhance_core_code'    => 1,
            'enable_cn_code_tag'   => 1,
        );

        return apply_filters('md_code_block_defaults', $defaults);
    }

    /**
     * 获取已合并默认值的配置
     */
    public function get_options($refresh = false) {
        if ($this->options === null || $refresh) {
            $saved = get_option(self::OPTION_NAME, array());
            if (!is_array($saved)) {
                $saved = array();
            }
            $this->options = wp_parse_args($saved, self::get_defaults());
        }
        return $this->options;
    }

    /**
     * 获取配色方案预设元数据
     */
    public static function get_color_schemes() {
        return array(
            'github' => array(
                'label' => 'GitHub 现代（默认）',
                'light' => array(
                    'bg'          => '#ffffff',
                    'header_bg'   => '#f6f8fa',
                    'border'      => '#d0d7de',
                    'text'        => '#24292f',
                    'muted'       => '#57606a',
                    'gutter_bg'   => '#f6f8fa',
                    'gutter_text' => '#8c959f',
                    'btn_hover'   => 'rgba(31, 35, 40, 0.06)',
                    'btn_active'  => 'rgba(9, 105, 218, 0.10)',
                    'accent'      => '#0969da',
                    'success'     => '#1a7f37',
                    'selection'   => 'rgba(9, 105, 218, 0.16)',
                    'shadow'      => '0 1px 2px rgba(31, 35, 40, 0.04), 0 4px 12px rgba(31, 35, 40, 0.03)',
                    'scrollbar'   => 'rgba(31, 35, 40, 0.22)',
                    'tok_comment' => '#6e7781',
                    'tok_punct'   => '#24292f',
                    'tok_prop'    => '#0550ae',
                    'tok_string'  => '#0a3069',
                    'tok_op'      => '#cf222e',
                    'tok_keyword' => '#cf222e',
                    'tok_func'    => '#8250df',
                    'tok_regex'   => '#953800',
                    'tok_class'   => '#953800',
                ),
                'dark' => array(
                    'bg'          => '#0d1117',
                    'header_bg'   => '#161b22',
                    'border'      => '#30363d',
                    'text'        => '#e6edf3',
                    'muted'       => '#8b949e',
                    'gutter_bg'   => '#12171f',
                    'gutter_text' => '#6e7681',
                    'btn_hover'   => 'rgba(240, 246, 252, 0.08)',
                    'btn_active'  => 'rgba(88, 166, 255, 0.16)',
                    'accent'      => '#58a6ff',
                    'success'     => '#3fb950',
                    'selection'   => 'rgba(88, 166, 255, 0.24)',
                    'shadow'      => '0 2px 8px rgba(0, 0, 0, 0.32)',
                    'scrollbar'   => 'rgba(240, 246, 252, 0.22)',
                    'tok_comment' => '#8b949e',
                    'tok_punct'   => '#e6edf3',
                    'tok_prop'    => '#79c0ff',
                    'tok_string'  => '#a5d6ff',
                    'tok_op'      => '#ff7b72',
                    'tok_keyword' => '#ff7b72',
                    'tok_func'    => '#d2a8ff',
                    'tok_regex'   => '#ffa657',
                    'tok_class'   => '#ffa657',
                ),
            ),
            'one' => array(
                'label' => 'One Light / One Dark Pro',
                'light' => array(
                    'bg'          => '#fafafa',
                    'header_bg'   => '#f0f0f2',
                    'border'      => '#dfe1e6',
                    'text'        => '#383a42',
                    'muted'       => '#696c77',
                    'gutter_bg'   => '#f3f4f6',
                    'gutter_text' => '#9d9fa6',
                    'btn_hover'   => 'rgba(56, 58, 66, 0.07)',
                    'btn_active'  => 'rgba(64, 120, 242, 0.12)',
                    'accent'      => '#4078f2',
                    'success'     => '#50a14f',
                    'selection'   => 'rgba(64, 120, 242, 0.18)',
                    'shadow'      => '0 1px 2px rgba(0, 0, 0, 0.04), 0 4px 12px rgba(0, 0, 0, 0.03)',
                    'scrollbar'   => 'rgba(56, 58, 66, 0.22)',
                    'tok_comment' => '#8a8c95',
                    'tok_punct'   => '#383a42',
                    'tok_prop'    => '#986801',
                    'tok_string'  => '#50a14f',
                    'tok_op'      => '#0184bc',
                    'tok_keyword' => '#a626a4',
                    'tok_func'    => '#4078f2',
                    'tok_regex'   => '#e45649',
                    'tok_class'   => '#c18401',
                ),
                'dark' => array(
                    'bg'          => '#282c34',
                    'header_bg'   => '#21252b',
                    'border'      => '#3b4048',
                    'text'        => '#abb2bf',
                    'muted'       => '#828997',
                    'gutter_bg'   => '#23272f',
                    'gutter_text' => '#5c6370',
                    'btn_hover'   => 'rgba(171, 178, 191, 0.10)',
                    'btn_active'  => 'rgba(97, 175, 239, 0.18)',
                    'accent'      => '#61afef',
                    'success'     => '#98c379',
                    'selection'   => 'rgba(97, 175, 239, 0.24)',
                    'shadow'      => '0 2px 10px rgba(0, 0, 0, 0.34)',
                    'scrollbar'   => 'rgba(171, 178, 191, 0.24)',
                    'tok_comment' => '#7f848e',
                    'tok_punct'   => '#abb2bf',
                    'tok_prop'    => '#d19a66',
                    'tok_string'  => '#98c379',
                    'tok_op'      => '#56b6c2',
                    'tok_keyword' => '#c678dd',
                    'tok_func'    => '#61afef',
                    'tok_regex'   => '#e06c75',
                    'tok_class'   => '#e5c07b',
                ),
            ),
            'tokyo' => array(
                'label' => 'Tokyo Night（柔和护眼）',
                'light' => array(
                    'bg'          => '#f7f8fc',
                    'header_bg'   => '#edeff7',
                    'border'      => '#d8dce8',
                    'text'        => '#343b58',
                    'muted'       => '#6172b0',
                    'gutter_bg'   => '#eff1f9',
                    'gutter_text' => '#8990b3',
                    'btn_hover'   => 'rgba(52, 59, 88, 0.07)',
                    'btn_active'  => 'rgba(52, 84, 138, 0.12)',
                    'accent'      => '#34548a',
                    'success'     => '#485e30',
                    'selection'   => 'rgba(52, 84, 138, 0.16)',
                    'shadow'      => '0 1px 2px rgba(52, 59, 88, 0.05), 0 4px 12px rgba(52, 59, 88, 0.04)',
                    'scrollbar'   => 'rgba(52, 59, 88, 0.22)',
                    'tok_comment' => '#7a81a6',
                    'tok_punct'   => '#343b58',
                    'tok_prop'    => '#965027',
                    'tok_string'  => '#485e30',
                    'tok_op'      => '#0f4b6e',
                    'tok_keyword' => '#5a4a78',
                    'tok_func'    => '#34548a',
                    'tok_regex'   => '#8c4351',
                    'tok_class'   => '#166775',
                ),
                'dark' => array(
                    'bg'          => '#1a1b26',
                    'header_bg'   => '#16161e',
                    'border'      => '#292e42',
                    'text'        => '#c0caf5',
                    'muted'       => '#787c99',
                    'gutter_bg'   => '#171822',
                    'gutter_text' => '#565f89',
                    'btn_hover'   => 'rgba(192, 202, 245, 0.09)',
                    'btn_active'  => 'rgba(122, 162, 247, 0.18)',
                    'accent'      => '#7aa2f7',
                    'success'     => '#9ece6a',
                    'selection'   => 'rgba(122, 162, 247, 0.26)',
                    'shadow'      => '0 3px 12px rgba(0, 0, 0, 0.42)',
                    'scrollbar'   => 'rgba(192, 202, 245, 0.22)',
                    'tok_comment' => '#6b74a1',
                    'tok_punct'   => '#a9b1d6',
                    'tok_prop'    => '#ff9e64',
                    'tok_string'  => '#9ece6a',
                    'tok_op'      => '#89ddff',
                    'tok_keyword' => '#bb9af7',
                    'tok_func'    => '#7aa2f7',
                    'tok_regex'   => '#f7768e',
                    'tok_class'   => '#2ac3de',
                ),
            ),
            'catppuccin' => array(
                'label' => 'Catppuccin Latte / Mocha',
                'light' => array(
                    'bg'          => '#eff1f5',
                    'header_bg'   => '#e6e9ef',
                    'border'      => '#ccd0da',
                    'text'        => '#4c4f69',
                    'muted'       => '#6c6f85',
                    'gutter_bg'   => '#e8ebf2',
                    'gutter_text' => '#8c8fa1',
                    'btn_hover'   => 'rgba(76, 79, 105, 0.08)',
                    'btn_active'  => 'rgba(30, 102, 245, 0.12)',
                    'accent'      => '#1e66f5',
                    'success'     => '#40a02b',
                    'selection'   => 'rgba(30, 102, 245, 0.16)',
                    'shadow'      => '0 1px 2px rgba(76, 79, 105, 0.05), 0 4px 12px rgba(76, 79, 105, 0.04)',
                    'scrollbar'   => 'rgba(76, 79, 105, 0.24)',
                    'tok_comment' => '#7c7f93',
                    'tok_punct'   => '#5c5f77',
                    'tok_prop'    => '#fe640b',
                    'tok_string'  => '#40a02b',
                    'tok_op'      => '#04a5e5',
                    'tok_keyword' => '#8839ef',
                    'tok_func'    => '#1e66f5',
                    'tok_regex'   => '#d20f39',
                    'tok_class'   => '#df8e1d',
                ),
                'dark' => array(
                    'bg'          => '#1e1e2e',
                    'header_bg'   => '#181825',
                    'border'      => '#313244',
                    'text'        => '#cdd6f4',
                    'muted'       => '#9399b2',
                    'gutter_bg'   => '#1a1a28',
                    'gutter_text' => '#6c7086',
                    'btn_hover'   => 'rgba(205, 214, 244, 0.09)',
                    'btn_active'  => 'rgba(137, 180, 250, 0.18)',
                    'accent'      => '#89b4fa',
                    'success'     => '#a6e3a1',
                    'selection'   => 'rgba(137, 180, 250, 0.24)',
                    'shadow'      => '0 3px 12px rgba(0, 0, 0, 0.38)',
                    'scrollbar'   => 'rgba(205, 214, 244, 0.22)',
                    'tok_comment' => '#7f849c',
                    'tok_punct'   => '#bac2de',
                    'tok_prop'    => '#fab387',
                    'tok_string'  => '#a6e3a1',
                    'tok_op'      => '#89dceb',
                    'tok_keyword' => '#cba6f7',
                    'tok_func'    => '#89b4fa',
                    'tok_regex'   => '#f38ba8',
                    'tok_class'   => '#f9e2af',
                ),
            ),
        );
    }

    private function __construct() {
        $this->plugin_url  = plugin_dir_url(__FILE__);
        $this->plugin_path = plugin_dir_path(__FILE__);

        add_action('init', array($this, 'init'));
        add_action('wp_enqueue_scripts', array($this, 'disable_default_code_block_styles'), 100);

        if (is_admin()) {
            new Markdown_Code_Block_Settings($this);
        }
    }

    /**
     * 初始化钩子（严格区分前后台，避免不必要的钩子开销）
     */
    public function init() {
        load_plugin_textdomain('markdown-code-block', false, dirname(plugin_basename(__FILE__)) . '/languages');

        add_shortcode('code', array($this, 'code_shortcode'));
        add_filter('no_texturize_shortcodes', array($this, 'exclude_from_texturize'));
        add_filter('no_texturize_tags', array($this, 'exclude_tags_from_texturize'));

        // 内容渲染管道：priority 9 保护/转换（在 do_blocks 之后、wptexturize/wpautop 之前），priority 12 恢复
        add_filter('the_content', array($this, 'convert_and_protect_code'), 9);
        add_filter('the_content', array($this, 'restore_protected_code'), 12);
        add_filter('render_block', array($this, 'filter_code_block_output'), 10, 2);

        if (!is_admin()) {
            add_action('wp_enqueue_scripts', array($this, 'prepare_frontend_assets'));
        } else {
            add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
            add_action('enqueue_block_editor_assets', array($this, 'enqueue_gutenberg_assets'));
            add_action('admin_init', array($this, 'init_classic_editor_hooks'));
        }
    }

    /**
     * 仅在用户具备编辑权限且处于文章编辑页时挂载经典编辑器扩展
     */
    public function init_classic_editor_hooks() {
        if (!current_user_can('edit_posts') && !current_user_can('edit_pages')) {
            return;
        }

        add_action('admin_print_footer_scripts', array($this, 'add_quicktags'));

        if (get_user_option('rich_editing') === 'true' && $this->asset_exists('assets/js/tinymce-plugin.js')) {
            add_filter('mce_buttons', array($this, 'add_tinymce_buttons'));
            add_filter('mce_external_plugins', array($this, 'add_tinymce_plugin'));
        }
    }

    /**
     * 防止 WordPress wptexturize 将 [code] 内的直引号/连字符转为弯引号/破折号
     */
    public function exclude_from_texturize($shortcodes) {
        $shortcodes[] = 'code';
        return $shortcodes;
    }

    /**
     * 防止 wptexturize 处理 <代码> 标签内容
     */
    public function exclude_tags_from_texturize($tags) {
        $tags[] = '代码';
        return $tags;
    }

    /**
     * 规范化语言标识（用于 Prism 类名匹配）
     */
    private function normalize_language($lang) {
        $lang = strtolower(trim((string) $lang));
        if ($lang === '') {
            return '';
        }

        $lang = preg_replace('/^language-/', '', $lang);
        $lang = preg_replace('/[^a-z0-9_+#.-]/', '', $lang);

        $aliases = apply_filters('md_code_block_language_aliases', array(
            'js'         => 'javascript',
            'mjs'        => 'javascript',
            'cjs'        => 'javascript',
            'ts'         => 'typescript',
            'py'         => 'python',
            'py3'        => 'python',
            'sh'         => 'bash',
            'shell'      => 'bash',
            'zsh'        => 'bash',
            'yml'        => 'yaml',
            'md'         => 'markdown',
            'rb'         => 'ruby',
            'rs'         => 'rust',
            'kt'         => 'kotlin',
            'c++'        => 'cpp',
            'cxx'        => 'cpp',
            'cc'         => 'cpp',
            'c#'         => 'csharp',
            'cs'         => 'csharp',
            'objc'       => 'objectivec',
            'dockerfile' => 'docker',
            'conf'       => 'nginx',
            'txt'        => 'plaintext',
            'text'       => 'plaintext',
            'plain'      => 'plaintext',
        ));

        return isset($aliases[$lang]) ? $aliases[$lang] : $lang;
    }

    /**
     * 将语言标识格式化为优雅的展示标题
     */
    private function format_language_title($raw_lang, $normalized_lang) {
        $raw_lower = strtolower(trim((string) $raw_lang));
        if ($raw_lower === 'sh' || $raw_lower === 'shell') {
            return 'Shell';
        }
        if ($raw_lower === 'zsh') {
            return 'Zsh';
        }

        $labels = array(
            'javascript'  => 'JavaScript',
            'typescript'  => 'TypeScript',
            'jsx'         => 'JSX',
            'tsx'         => 'TSX',
            'php'         => 'PHP',
            'python'      => 'Python',
            'html'        => 'HTML',
            'css'         => 'CSS',
            'scss'        => 'SCSS',
            'sass'        => 'Sass',
            'less'        => 'Less',
            'bash'        => 'Bash',
            'powershell'  => 'PowerShell',
            'batch'       => 'Batch',
            'sql'         => 'SQL',
            'mysql'       => 'MySQL',
            'postgresql'  => 'PostgreSQL',
            'json'        => 'JSON',
            'yaml'        => 'YAML',
            'toml'        => 'TOML',
            'xml'         => 'XML',
            'ini'         => 'INI',
            'go'          => 'Go',
            'rust'        => 'Rust',
            'java'        => 'Java',
            'kotlin'      => 'Kotlin',
            'swift'       => 'Swift',
            'c'           => 'C',
            'cpp'         => 'C++',
            'csharp'      => 'C#',
            'ruby'        => 'Ruby',
            'perl'        => 'Perl',
            'lua'         => 'Lua',
            'dart'        => 'Dart',
            'docker'      => 'Dockerfile',
            'nginx'       => 'Nginx',
            'apacheconf'  => 'Apache',
            'makefile'    => 'Makefile',
            'markdown'    => 'Markdown',
            'diff'        => 'Diff',
            'git'         => 'Git',
            'graphql'     => 'GraphQL',
            'regex'       => 'RegExp',
            'vim'         => 'Vim',
            'plaintext'   => 'Text',
        );

        if ($normalized_lang !== '' && isset($labels[$normalized_lang])) {
            return $labels[$normalized_lang];
        }

        if ($normalized_lang !== '') {
            return strtoupper($normalized_lang);
        }

        return '代码';
    }

    /**
     * 解析布尔型短代码覆盖参数
     */
    private function parse_optional_bool($value, $default) {
        if ($value === null || $value === '') {
            return (bool) $default;
        }
        $normalized = strtolower(trim((string) $value));
        if (in_array($normalized, array('1', 'true', 'yes', 'on'), true)) {
            return true;
        }
        if (in_array($normalized, array('0', 'false', 'no', 'off'), true)) {
            return false;
        }
        return (bool) $default;
    }

    /**
     * 从 HTML 编码块（core/code、wp-block-code、markdown-code/code 等）安全提取纯文本代码：
     * 先还原 <br> 并剥离编辑器误混入的富文本排版标签（如粘贴带斜体注释产生的 <em>），
     * 再解码真实代码中的 HTML 实体（用户手写的 HTML 代码已编码为 &lt;em&gt;，100% 完整保留）
     */
    private function extract_code_from_html($raw) {
        $raw = (string) $raw;
        // 快速路径：无原始 < 标签时直接跳过全部标签清理正则（大文件零开销）
        if (strpos($raw, '<') !== false) {
            if (stripos($raw, '<br') !== false) {
                $converted = preg_replace('/<br\s*\/?>/i', "\n", $raw);
                if ($converted !== null) {
                    $raw = $converted;
                }
            }
            $stripped = preg_replace('/<\/?(?:em|strong|i|b|u|s|del|ins|mark|span|font|sub|sup|small|big|kbd|samp|var|a|p|div)\b[^>]*>/i', '', $raw);
            if ($stripped !== null) {
                $raw = $stripped;
            }
        }
        $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return str_replace("\xC2\xA0", ' ', $decoded);
    }

    /**
     * 安全解码 HTML 实体并将不间断空格转为普通空格（避免复制代码报错）
     */
    private function decode_html_code($raw) {
        $decoded = html_entity_decode((string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return str_replace("\xC2\xA0", ' ', $decoded);
    }

    /**
     * 规范化换行并仅裁剪首尾空行，保留第一行缩进（大文件零无效正则扫描）
     */
    private function normalize_code_whitespace($code) {
        $code = str_replace(array("\r\n", "\r"), "\n", (string) $code);
        if ($code === '') {
            return '';
        }
        if ($code[0] === "\n" || $code[0] === ' ' || $code[0] === "\t") {
            $t = preg_replace('/\A(?:[ \t]*\n)+/', '', $code);
            if ($t !== null) {
                $code = $t;
            }
        }
        $len = strlen($code);
        if ($len > 0 && ($code[$len - 1] === "\n" || $code[$len - 1] === ' ' || $code[$len - 1] === "\t")) {
            $t = preg_replace('/(?:\n[ \t]*)+\z/', '', $code);
            if ($t !== null) {
                $code = $t;
            }
        }
        return $code;
    }

    /**
     * 将超长代码在服务端按空行/块边界切分为 ~100 行分块，配合 CSS content-visibility: auto
     * 使浏览器首次绘制时直接跳过屏外数千行排版与整形，彻底消除长代码首屏 2–3 秒卡顿
     */
    private function build_server_chunked_html($code_escaped, $line_height_px) {
        $lines      = explode("\n", $code_escaped);
        $total      = count($lines);
        $chunk_size = 100;
        $html       = '';
        $start      = 0;
        $chunk_idx  = 0;

        while ($start < $total) {
            $target = min($total, $start + $chunk_size);
            if ($target < $total) {
                $best = $target;
                $lo   = max($start + 40, $target - 15);
                $hi   = min($total - 1, $target + 15);
                // 优先在空行之前或顶层 } 之后切分，确保分块末尾不落空行，避免行高折叠
                for ($k = $target; $k >= $lo; $k--) {
                    if (trim($lines[$k]) === '' || trim($lines[$k - 1]) === '}') {
                        $best = $k;
                        break;
                    }
                }
                if ($best === $target) {
                    for ($f = $target + 1; $f <= $hi; $f++) {
                        if (trim($lines[$f]) === '' || trim($lines[$f - 1]) === '}') {
                            $best = $f;
                            break;
                        }
                    }
                }
                $target = $best;
            }

            $count      = $target - $start;
            $is_first   = ($chunk_idx === 0);
            $is_last    = ($target >= $total);
            $est_height = ($count * $line_height_px) + ($is_first ? 16 : 0) + ($is_last ? 16 : 0);
            $slice_text = implode("\n", array_slice($lines, $start, $count));

            $html .= '<span class="mdcb-chunk" data-start="' . $start . '" style="contain-intrinsic-size:auto ' . $est_height . 'px">' . $slice_text . '</span>';

            $start = $target;
            $chunk_idx++;
        }

        return $html;
    }

    /**
     * 核心渲染逻辑（供短代码、自定义标签和 Gutenberg 块共用，禁止递归调用 do_shortcode）
     *
     * @param string $code_content 原始纯文本代码（传入时已是解码状态）
     * @param string $lang         语言标识
     * @param string $title        显示标题
     * @param array  $args         单块级覆盖参数（line, wrap, collapse, highlight）
     * @return string              完整 HTML
     */
    private function render_markup($code_content, $lang = '', $title = '', $args = array()) {
        $options = $this->get_options();

        $raw_lang = trim((string) $lang);
        if ($raw_lang === '' && !empty($options['default_language'])) {
            $raw_lang = trim((string) $options['default_language']);
        }

        $normalized_lang = $this->normalize_language($raw_lang);
        $code_plain      = $this->normalize_code_whitespace($code_content);
        $line_count      = ($code_plain === '') ? 0 : (substr_count($code_plain, "\n") + 1);
        $code_escaped    = htmlspecialchars($code_plain, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // 防止代码块内的 [shortcode] 被后续 do_shortcode 误解析
        $code_escaped    = str_replace(array('[', ']'), array('&#91;', '&#93;'), $code_escaped);

        $lang_class = ($normalized_lang !== '') ? ' language-' . sanitize_html_class($normalized_lang) : '';

        // RSS / Atom 订阅输出纯净语义化代码，不附带交互按钮
        if (is_feed()) {
            return '<pre><code' . ($lang_class !== '' ? ' class="' . esc_attr(trim($lang_class)) . '"' : '') . '>' . $code_escaped . '</code></pre>';
        }

        // 触发按需资源加载兜底（适用于文章列表页、小工具、自定义模板等场景）
        $this->ensure_frontend_assets();

        $display_title = (trim((string) $title) !== '')
            ? trim((string) $title)
            : $this->format_language_title($raw_lang, $normalized_lang);

        $show_line_numbers    = $this->parse_optional_bool(isset($args['line']) ? $args['line'] : '', !empty($options['show_line_numbers']));
        $wrap_default         = $this->parse_optional_bool(isset($args['wrap']) ? $args['wrap'] : '', !empty($options['wrap_default']));
        $show_copy_button     = !empty($options['show_copy_button']);
        $auto_collapse        = !empty($options['auto_collapse']);
        $collapse_threshold   = max(5, min(200, intval($options['collapse_threshold'])));
        $force_collapse       = null;
        if (isset($args['collapse']) && $args['collapse'] !== '') {
            $force_collapse = $this->parse_optional_bool($args['collapse'], false);
            $auto_collapse  = $force_collapse;
        }

        // 若启用自动折叠或强制折叠，务必展示折叠按钮，避免代码块永久无法展开
        $show_collapse_button = !empty($options['show_collapse_button']) || $auto_collapse || ($force_collapse === true);

        $theme_mode = isset($options['theme_mode']) ? $options['theme_mode'] : 'auto';
        if (!in_array($theme_mode, array('auto', 'light', 'dark'), true)) {
            $theme_mode = 'auto';
        }

        $font_size      = max(12, min(18, intval($options['font_size'])));
        $line_height_px = (int) round($font_size * 1.65);
        $use_chunks     = $this->asset_exists('assets/js/md-code-block.js') && ($line_count > 150 || strlen($code_plain) > 12000);
        $start_collapsed = ($force_collapse === true) || ($auto_collapse && $line_count > $collapse_threshold);

        $classes = array('md-code-block', 'theme-' . $theme_mode);
        if ($wrap_default) {
            $classes[] = 'wrap-enabled';
        }
        if ($show_line_numbers) {
            $classes[] = 'line-numbers';
        }
        if (!empty($options['show_mac_dots'])) {
            $classes[] = 'has-mac-dots';
        }
        if ($use_chunks) {
            $classes[] = 'mdcb-chunked';
        }
        if ($start_collapsed) {
            $classes[] = 'collapsed';
        }

        $block_inline_style = '';
        if ($start_collapsed) {
            $preview_rows = min($collapse_threshold, 12);
            $collapsed_h  = ($preview_rows * $line_height_px) + 32;
            $block_inline_style = ' style="--mdcb-collapsed-h:' . $collapsed_h . 'px"';
        }

        $this->block_counter++;
        $container_id = 'mdcb-code-' . $this->block_counter;

        $data_attrs = sprintf(
            ' data-theme-mode="%s" data-auto-collapse="%s" data-collapse-threshold="%d" data-line-count="%d"',
            esc_attr($theme_mode),
            $auto_collapse ? 'true' : 'false',
            $collapse_threshold,
            $line_count
        );
        if ($normalized_lang !== '') {
            $data_attrs .= ' data-language="' . esc_attr($normalized_lang) . '"';
        }
        if ($force_collapse === true) {
            $data_attrs .= ' data-force-collapse="true"';
        }

        $pre_extra_attrs = '';
        if (!empty($args['highlight'])) {
            $highlight_clean = preg_replace('/[^0-9,\-\s]/', '', (string) $args['highlight']);
            if ($highlight_clean !== '') {
                $pre_extra_attrs .= ' data-line="' . esc_attr(trim($highlight_clean)) . '"';
            }
        }

        $region_label = sprintf('代码块：%s', $display_title);

        $output  = '<div class="' . esc_attr(implode(' ', $classes)) . '"' . $data_attrs . $block_inline_style . ' role="region" aria-label="' . esc_attr($region_label) . '">';
        $output .= '<div class="code-header">';
        $output .= '<span class="code-title" title="' . esc_attr($display_title) . '">' . esc_html($display_title) . '</span>';
        $output .= '<span class="code-controls">';
        $output .= '<button type="button" class="toggle-btn wrap-toggle' . ($wrap_default ? ' active' : '') . '" aria-pressed="' . ($wrap_default ? 'true' : 'false') . '" title="切换自动换行">换行</button>';
        $output .= '<button type="button" class="toggle-btn line-toggle' . ($show_line_numbers ? ' active' : '') . '" aria-pressed="' . ($show_line_numbers ? 'true' : 'false') . '" title="切换显示行号">行号</button>';

        if ($show_copy_button) {
            $output .= '<button type="button" class="copy-code-btn" aria-label="复制代码" title="复制代码">复制</button>';
        }

        if ($show_collapse_button) {
            $output .= '<button type="button" class="collapse-code-btn" aria-expanded="' . ($start_collapsed ? 'false' : 'true') . '" aria-controls="' . esc_attr($container_id) . '" aria-label="' . ($start_collapsed ? '展开代码' : '折叠代码') . '" title="折叠或展开代码">' . ($start_collapsed ? '+' : '−') . '</button>';
        }

        $output .= '</span>';
        $output .= '</div>';

        $code_inner_html = $use_chunks
            ? $this->build_server_chunked_html($code_escaped, $line_height_px)
            : $code_escaped;

        $output .= '<pre id="' . esc_attr($container_id) . '" class="code-container" tabindex="0"' . $pre_extra_attrs . '>';
        $output .= '<code' . ($lang_class !== '' ? ' class="' . esc_attr(trim($lang_class)) . '"' : '') . '>' . $code_inner_html . '</code>';
        $output .= '</pre>';
        $output .= '</div>';

        return apply_filters('md_code_block_markup', $output, $code_plain, $normalized_lang, $display_title, $args);
    }

    /**
     * 短代码处理函数：[code lang="php" title="demo.php" line="1" wrap="1" collapse="0" highlight="2,5-7"]
     */
    public function code_shortcode($atts, $content = null) {
        $atts = shortcode_atts(array(
            'lang'      => '',
            'title'     => '',
            'line'      => '',
            'wrap'      => '',
            'collapse'  => '',
            'highlight' => '',
        ), $atts, 'code');

        $raw_code    = (string) $content;
        $norm_lang   = $this->normalize_language($atts['lang']);
        $markup_like = in_array($norm_lang, array('html', 'xml', 'svg', 'markup', 'php', 'jsx', 'tsx', 'vue', 'markdown'), true);
        // 针对非标记语言短代码中混入可视化编辑器富文本注释（如 <em># 注释</em>）做定向清理，不伤及真实 HTML 代码
        if (!$markup_like && strpos($raw_code, '<') !== false && preg_match('/<(?:em|strong|span)\b[^>]*>\s*#/i', $raw_code)) {
            $cleaned = preg_replace('/<\/?(?:em|strong|i|b|span|mark|font)\b[^>]*>/i', '', $raw_code);
            if ($cleaned !== null) {
                $raw_code = $cleaned;
            }
        }

        return $this->render_markup(
            $raw_code,
            $atts['lang'],
            $atts['title'],
            array(
                'line'      => $atts['line'],
                'wrap'      => $atts['wrap'],
                'collapse'  => $atts['collapse'],
                'highlight' => $atts['highlight'],
            )
        );
    }

    /**
     * 创建占位符以保护已渲染的代码块免受 wpautop / wptexturize / do_shortcode 破坏
     */
    private function stash_html($html) {
        $this->placeholder_seq++;
        $token = '<!--MDCB_PH_' . $this->placeholder_seq . '-->';
        $this->placeholders[$token] = $html;
        return $token;
    }

    /**
     * 从 HTML 属性字符串中提取 language-xxx 类名
     */
    private function extract_language_from_attrs($attr_string) {
        if (!empty($attr_string) && preg_match('/\blanguage-([a-z0-9_+#.-]+)/i', $attr_string, $m)) {
            return $m[1];
        }
        return '';
    }

    /**
     * 自动转换并保护 [code] 短代码、<代码> 标签以及旧版 wp-block-code
     * 运行在 priority 9（do_blocks 之后，wptexturize 与 wpautop 之前），彻底杜绝 <p>/<br> 与弯引号污染
     */
    public function convert_and_protect_code($content) {
        if (!is_string($content) || $content === '') {
            return $content;
        }

        $options = $this->get_options();

        // 1. 转换中文 <代码 ...>...</代码> 标签（先于 [code] 执行，避免误解析示例中的短代码）
        if (!empty($options['enable_cn_code_tag']) && strpos($content, '<代码') !== false) {
            $result = preg_replace_callback(
                '/<代码(\s+[^>]*)?>(.*?)<\/代码>/isu',
                function ($m) {
                    $raw_attrs = isset($m[1]) ? trim($m[1]) : '';
                    $atts      = ($raw_attrs !== '') ? shortcode_parse_atts($raw_attrs) : array();
                    if (!is_array($atts)) {
                        $atts = array();
                    }
                    $lang  = isset($atts['lang']) ? $atts['lang'] : '';
                    $title = isset($atts['title']) ? $atts['title'] : '';
                    $html  = $this->render_markup($this->extract_code_from_html($m[2]), $lang, $title, $atts);
                    return $this->stash_html($html);
                },
                $content
            );

            if ($result !== null) {
                $content = $result;
            }
        }

        // 2. 转换残留的经典/旧版 wp-block-code（自动保留原有 language-xxx 类名）
        if (!empty($options['enhance_core_code']) && strpos($content, 'wp-block-code') !== false) {
            $result = preg_replace_callback(
                '/<pre\b([^>]*class=["\'][^"\']*wp-block-code[^"\']*["\'][^>]*)>\s*<code\b([^>]*)>(.*?)<\/code>\s*<\/pre>/is',
                function ($m) {
                    $lang = $this->extract_language_from_attrs($m[2]);
                    if ($lang === '') {
                        $lang = $this->extract_language_from_attrs($m[1]);
                    }
                    $html = $this->render_markup($this->extract_code_from_html($m[3]), $lang);
                    return $this->stash_html($html);
                },
                $content
            );

            if ($result !== null) {
                $content = $result;
            }
        }

        // 3. 提前拦截并保护 [code]...[/code] 短代码（避开 wpautop 与 wptexturize 破坏）
        if (strpos($content, '[code') !== false) {
            $pattern = '/' . get_shortcode_regex(array('code')) . '/s';
            $result  = preg_replace_callback($pattern, function ($m) {
                // 兼容 WordPress 双中括号转义 [[code]]，留给原生 do_shortcode 剥离外层括号
                if ($m[1] === '[' && $m[6] === ']') {
                    return $m[0];
                }
                $atts = shortcode_parse_atts($m[3]);
                if (!is_array($atts)) {
                    $atts = array();
                }
                $inner = isset($m[5]) ? $m[5] : '';
                return $this->stash_html($this->code_shortcode($atts, $inner));
            }, $content);

            if ($result !== null) {
                $content = $result;
            }
        }

        return $content;
    }

    /**
     * 在 wpautop / do_shortcode 之后还原受保护的代码块 HTML（顺带清理 wpautop 包裹的空 <p>）
     */
    public function restore_protected_code($content) {
        if (empty($this->placeholders) || !is_string($content) || strpos($content, '<!--MDCB_PH_') === false) {
            return $content;
        }

        $result = preg_replace_callback(
            '/(?:<p>\s*)?(<!--MDCB_PH_\d+-->)(?:\s*<\/p>)?/',
            function ($m) {
                $token = $m[1];
                if (isset($this->placeholders[$token])) {
                    $html = $this->placeholders[$token];
                    unset($this->placeholders[$token]);
                    return $html;
                }
                return $m[0];
            },
            $content
        );

        return ($result !== null) ? $result : $content;
    }

    /**
     * 过滤 Gutenberg core/code 与自定义 markdown-code/code 块输出
     * 自动提取 attrs.language、className 或 code 标签中的语言，并清理误粘贴的富文本标签
     */
    public function filter_code_block_output($block_content, $block) {
        if (empty($block['blockName'])) {
            return $block_content;
        }

        $block_name = $block['blockName'];
        $options    = $this->get_options();

        if ($block_name === 'core/code') {
            if (empty($options['enhance_core_code'])) {
                return $block_content;
            }
        } elseif ($block_name !== 'markdown-code/code') {
            return $block_content;
        }

        if (preg_match('/<code\b([^>]*)>(.*?)<\/code>/is', $block_content, $matches)) {
            $attrs = isset($block['attrs']) && is_array($block['attrs']) ? $block['attrs'] : array();
            $lang  = !empty($attrs['language']) ? $attrs['language'] : '';

            if ($lang === '') {
                $lang = $this->extract_language_from_attrs($matches[1]);
            }
            if ($lang === '' && !empty($attrs['className'])) {
                $lang = $this->extract_language_from_attrs($attrs['className']);
            }
            if ($lang === '') {
                // 仅检查 <code 之前的开标签（如 <pre class="language-xxx">），绝不扫描整段长代码正文
                $code_pos = stripos($block_content, '<code');
                if ($code_pos !== false && $code_pos > 0) {
                    $lang = $this->extract_language_from_attrs(substr($block_content, 0, min($code_pos, 512)));
                }
            }

            $title = !empty($attrs['title']) ? $attrs['title'] : '';
            $args  = array();
            if ($block_name === 'markdown-code/code' && array_key_exists('showLineNumbers', $attrs)) {
                $args['line'] = $attrs['showLineNumbers'] ? '1' : '0';
            }

            return $this->render_markup($this->extract_code_from_html($matches[2]), $lang, $title, $args);
        }

        return $block_content;
    }

    /**
     * 检测插件相对路径文件是否存在（带请求级缓存）
     */
    private function asset_exists($relative_path) {
        if (!isset($this->asset_cache[$relative_path])) {
            $full_path = $this->plugin_path . ltrim($relative_path, '/');
            $exists    = is_file($full_path);
            $this->asset_cache[$relative_path] = array(
                'exists' => $exists,
                'ver'    => $exists ? (self::VERSION . '.' . filemtime($full_path)) : self::VERSION,
            );
        }
        return $this->asset_cache[$relative_path]['exists'];
    }

    /**
     * 获取静态资源版本号（结合插件版本与文件修改时间，自动刷新浏览器缓存）
     */
    private function asset_version($relative_path) {
        $this->asset_exists($relative_path);
        return $this->asset_cache[$relative_path]['ver'];
    }

    /**
     * 构建脚本注册参数（WP 6.3+ 启用 defer 非阻塞加载，旧版本无缝降级）
     */
    private function get_script_args() {
        global $wp_version;
        if (isset($wp_version) && version_compare($wp_version, '6.3', '>=')) {
            return array(
                'in_footer' => true,
                'strategy'  => 'defer',
            );
        }
        return true;
    }

    /**
     * 预检测当前查询的页面/文章列表是否包含代码块（零额外数据库查询，避免 FOUC）
     */
    private function page_likely_has_code() {
        $options = $this->get_options();
        if (empty($options['lazy_load'])) {
            return true;
        }

        $has_code = false;
        global $wp_query;

        $posts_to_check = array();
        if (is_singular()) {
            $post = get_queried_object();
            if ($post instanceof WP_Post) {
                $posts_to_check[] = $post;
            }
        } elseif ($wp_query instanceof WP_Query && !empty($wp_query->posts) && is_array($wp_query->posts)) {
            $posts_to_check = $wp_query->posts;
        }

        foreach ($posts_to_check as $post) {
            if (!($post instanceof WP_Post) || !is_string($post->post_content) || $post->post_content === '') {
                continue;
            }
            $content = $post->post_content;
            if (
                strpos($content, '<!-- wp:code') !== false ||
                strpos($content, '<!-- wp:markdown-code/code') !== false ||
                strpos($content, '[code') !== false ||
                strpos($content, '<代码') !== false ||
                strpos($content, 'wp-block-code') !== false ||
                strpos($content, 'wp-block-markdown-code') !== false ||
                strpos($content, 'md-code-block') !== false
            ) {
                $has_code = true;
                break;
            }
        }

        return (bool) apply_filters('md_code_block_should_enqueue', $has_code);
    }

    /**
     * 注册前端资源，并在检测到代码块时于 <head> 阶段入队（零闪烁）
     */
    public function prepare_frontend_assets() {
        $this->register_frontend_assets();

        if ($this->page_likely_has_code()) {
            $this->ensure_frontend_assets();
        }
    }

    /**
     * 注册前端样式与脚本（无 Prism 文件或无外部 assets 时自动降级，杜绝依赖链断裂与 404）
     */
    private function register_frontend_assets() {
        if ($this->assets_registered) {
            return;
        }
        $this->assets_registered = true;

        $style_deps  = array();
        $script_deps = array();
        $script_args = $this->get_script_args();

        // 1. Prism 样式（可选，仅在文件存在时注册）
        if ($this->asset_exists('assets/css/prism.css')) {
            wp_register_style(
                'prism-css',
                $this->plugin_url . 'assets/css/prism.css',
                array(),
                $this->asset_version('assets/css/prism.css')
            );
            $style_deps[] = 'prism-css';
        }

        // 2. 插件主样式（外部 CSS 存在时仅内联 ~1.5KB 动态变量，大幅精简页面 HTML；缺失时自动启用独立样式兜底）
        $has_external_css = $this->asset_exists('assets/css/md-code-block.css');
        if ($has_external_css) {
            wp_register_style(
                'md-code-block-style',
                $this->plugin_url . 'assets/css/md-code-block.css',
                $style_deps,
                $this->asset_version('assets/css/md-code-block.css')
            );
            wp_add_inline_style('md-code-block-style', $this->minify_css($this->get_dynamic_vars_css()));
        } else {
            wp_register_style('md-code-block-style', false, $style_deps, self::VERSION);
            $inline_css = $this->get_standalone_base_css() . $this->get_theme_and_polish_css();
            wp_add_inline_style('md-code-block-style', $this->minify_css($inline_css));
        }

        // 3. Prism 脚本（提前设置 Prism.manual = true，彻底禁用同步全页高亮避免长代码卡死页面）
        if ($this->asset_exists('assets/js/prism.js')) {
            wp_register_script(
                'prism',
                $this->plugin_url . 'assets/js/prism.js',
                array(),
                $this->asset_version('assets/js/prism.js'),
                $script_args
            );
            wp_add_inline_script('prism', 'window.Prism=window.Prism||{};window.Prism.manual=true;', 'before');
            $script_deps[] = 'prism';
        }

        // 4. 插件交互脚本（外部 md-code-block.js 已集成 Web Worker 异步高亮与极速行号对齐；缺失时启用内置兜底）
        $has_external_js = $this->asset_exists('assets/js/md-code-block.js');
        if ($has_external_js) {
            wp_register_script(
                'md-code-block-script',
                $this->plugin_url . 'assets/js/md-code-block.js',
                $script_deps,
                $this->asset_version('assets/js/md-code-block.js'),
                $script_args
            );
        } else {
            wp_register_script('md-code-block-script', false, $script_deps, self::VERSION, true);
            wp_add_inline_script('md-code-block-script', $this->get_standalone_js());
            wp_add_inline_script('md-code-block-script', $this->get_line_numbers_sync_js(), 'after');
        }

        // 保持 MDCodeBlockSettings 完整字段与默认值一致性
        $options = $this->get_options();
        wp_localize_script('md-code-block-script', 'MDCodeBlockSettings', array(
            'showLineNumbers'    => !empty($options['show_line_numbers']),
            'showCopyButton'     => !empty($options['show_copy_button']),
            'showCollapseButton' => !empty($options['show_collapse_button']) || !empty($options['auto_collapse']),
            'wrapDefault'        => !empty($options['wrap_default']),
            'autoCollapse'       => !empty($options['auto_collapse']),
            'collapseThreshold'  => max(5, min(200, intval($options['collapse_threshold']))),
            'themeMode'          => isset($options['theme_mode']) ? $options['theme_mode'] : 'auto',
            'colorScheme'        => isset($options['color_scheme']) ? $options['color_scheme'] : 'github',
        ));
    }

    /**
     * 立即入队前端资源（支持中途按需兜底触发，幂等）
     */
    private function ensure_frontend_assets() {
        if ($this->assets_enqueued || is_admin()) {
            return;
        }

        if (!$this->assets_registered) {
            $this->register_frontend_assets();
        }

        $this->assets_enqueued = true;
        wp_enqueue_style('md-code-block-style');
        wp_enqueue_script('md-code-block-script');
    }

    /**
     * 精简内联 CSS，减少页面 HTML 体积（保留冒号前空格，避免破坏 ::selection 等后代伪元素选择器）
     */
    private function minify_css($css) {
        $minified = preg_replace('/\/\*[\s\S]*?\*\//', '', (string) $css);
        if ($minified !== null) {
            $css = $minified;
        }
        $minified = preg_replace('/\s+/', ' ', $css);
        if ($minified !== null) {
            $css = $minified;
        }
        $minified = preg_replace('/\s*([{};,>~])\s*/', '$1', $css);
        if ($minified !== null) {
            $css = $minified;
        }
        $css = str_replace(';}', '}', $css);
        return trim($css);
    }

    /**
     * 生成 data URI 格式的 SVG 遮罩图标
     */
    private function svg_mask_url($svg) {
        return 'url("data:image/svg+xml,' . rawurlencode($svg) . '")';
    }

    /**
     * 将配色数组格式化为 CSS 自定义变量声明
     */
    private function build_palette_vars($palette) {
        return sprintf(
            '--mdcb-bg:%s;--mdcb-header-bg:%s;--mdcb-border:%s;--mdcb-text:%s;--mdcb-muted:%s;' .
            '--mdcb-gutter-bg:%s;--mdcb-gutter-text:%s;--mdcb-btn-hover:%s;--mdcb-btn-active:%s;' .
            '--mdcb-accent:%s;--mdcb-success:%s;--mdcb-selection:%s;--mdcb-shadow:%s;--mdcb-scrollbar:%s;' .
            '--mdcb-tok-comment:%s;--mdcb-tok-punct:%s;--mdcb-tok-prop:%s;--mdcb-tok-string:%s;' .
            '--mdcb-tok-op:%s;--mdcb-tok-keyword:%s;--mdcb-tok-func:%s;--mdcb-tok-regex:%s;--mdcb-tok-class:%s;',
            $palette['bg'],
            $palette['header_bg'],
            $palette['border'],
            $palette['text'],
            $palette['muted'],
            $palette['gutter_bg'],
            $palette['gutter_text'],
            $palette['btn_hover'],
            $palette['btn_active'],
            $palette['accent'],
            $palette['success'],
            $palette['selection'],
            $palette['shadow'],
            $palette['scrollbar'],
            $palette['tok_comment'],
            $palette['tok_punct'],
            $palette['tok_prop'],
            $palette['tok_string'],
            $palette['tok_op'],
            $palette['tok_keyword'],
            $palette['tok_func'],
            $palette['tok_regex'],
            $palette['tok_class']
        );
    }

    /**
     * 轻量动态 CSS 变量（外部 md-code-block.css 存在时仅内联此段 ~1.5KB 变量，减少 HTML 体积）
     */
    private function get_dynamic_vars_css() {
        $options          = $this->get_options();
        $schemes          = self::get_color_schemes();
        $scheme_key       = isset($options['color_scheme'], $schemes[$options['color_scheme']]) ? $options['color_scheme'] : 'github';
        $scheme           = $schemes[$scheme_key];
        $light_vars       = $this->build_palette_vars($scheme['light']);
        $dark_vars        = $this->build_palette_vars($scheme['dark']);
        $font_size        = max(12, min(18, intval($options['font_size'])));
        $line_height_px   = (int) round($font_size * 1.65);
        $mobile_font_size = max(11, $font_size - 1);
        $mobile_lh_px     = (int) round($mobile_font_size * 1.65);
        $max_height       = max(0, min(2000, intval($options['max_height'])));
        $max_height_css   = ($max_height > 0)
            ? ".md-code-block:not(.collapsed) .code-container{max-height:{$max_height}px;overflow-y:auto;}"
            : '';

        return "
            .md-code-block {
                {$light_vars}
                --mdcb-font-size: {$font_size}px;
                --mdcb-line-height: {$line_height_px}px;
            }
            @media (prefers-color-scheme: dark) {
                .md-code-block.theme-auto,
                .md-code-block[data-theme-mode=\"auto\"] {
                    {$dark_vars}
                }
            }
            html.dark .md-code-block.theme-auto,
            html.dark-mode .md-code-block.theme-auto,
            html[data-theme=\"dark\"] .md-code-block.theme-auto,
            html[data-color-scheme=\"dark\"] .md-code-block.theme-auto,
            html[data-bs-theme=\"dark\"] .md-code-block.theme-auto,
            body.dark .md-code-block.theme-auto,
            body.dark-mode .md-code-block.theme-auto,
            body.night-mode .md-code-block.theme-auto,
            .dark-theme .md-code-block.theme-auto {
                {$dark_vars}
            }
            html.light .md-code-block.theme-auto,
            html[data-theme=\"light\"] .md-code-block.theme-auto,
            html[data-color-scheme=\"light\"] .md-code-block.theme-auto,
            html[data-bs-theme=\"light\"] .md-code-block.theme-auto,
            body.light .md-code-block.theme-auto,
            body.light-mode .md-code-block.theme-auto {
                {$light_vars}
            }
            .md-code-block.theme-dark,
            .md-code-block[data-theme-mode=\"dark\"] {
                {$dark_vars}
            }
            .md-code-block.theme-light,
            .md-code-block[data-theme-mode=\"light\"] {
                {$light_vars}
            }
            {$max_height_css}
            @media (max-width: 640px) {
                .md-code-block .code-container {
                    --mdcb-font-size: {$mobile_font_size}px;
                    --mdcb-line-height: {$mobile_lh_px}px;
                }
            }
        ";
    }

    /**
     * 现代主题与视觉打磨样式（独立单文件模式兜底，无外部 md-code-block.css 时注入）
     */
    private function get_theme_and_polish_css() {
        $options    = $this->get_options();
        $schemes    = self::get_color_schemes();
        $scheme_key = isset($options['color_scheme'], $schemes[$options['color_scheme']]) ? $options['color_scheme'] : 'github';
        $scheme     = $schemes[$scheme_key];

        $light_vars = $this->build_palette_vars($scheme['light']);
        $dark_vars  = $this->build_palette_vars($scheme['dark']);

        $font_size         = max(12, min(18, intval($options['font_size'])));
        $line_height_px    = (int) round($font_size * 1.65);
        $mobile_font_size  = max(11, $font_size - 1);
        $mobile_lh_px      = (int) round($mobile_font_size * 1.65);
        $max_height        = max(0, min(2000, intval($options['max_height'])));

        $icon_wrap  = $this->svg_mask_url('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="#000" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4h12M2 8h9a2.5 2.5 0 0 1 0 5H8m0 0 2-2m-2 2 2 2M2 12h3"/></svg>');
        $icon_line  = $this->svg_mask_url('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="#000" stroke-width="1.5" stroke-linecap="round"><path d="M6 2.5 4.5 13.5M11.5 2.5 10 13.5M2.5 6h11M2 10h11"/></svg>');
        $icon_copy  = $this->svg_mask_url('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="#000" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5.5" y="5.5" width="8" height="8" rx="1.5"/><path d="M3.5 10.5H3A1.5 1.5 0 0 1 1.5 9V3A1.5 1.5 0 0 1 3 1.5h6A1.5 1.5 0 0 1 10.5 3v.5"/></svg>');
        $icon_check = $this->svg_mask_url('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="#000" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5 6.5 12 13 4.5"/></svg>');

        $max_height_css = '';
        if ($max_height > 0) {
            $max_height_css = ".md-code-block:not(.collapsed) .code-container{max-height:{$max_height}px;overflow-y:auto;}";
        }

        return "
            /* === WP Code Plugin v" . self::VERSION . " Design Tokens === */
            .md-code-block {
                {$light_vars}
                --mdcb-font-size: {$font_size}px;
                --mdcb-line-height: {$line_height_px}px;
                --mdcb-pad-y: 16px;
                --mdcb-gutter-w: 3.3em;
                --mdcb-code-pl: 4.1em;
                --mdcb-radius: 10px;
                --mdcb-font-mono: 'JetBrains Mono', 'Fira Code', 'Cascadia Code', 'SFMono-Regular', ui-monospace, Menlo, Monaco, Consolas, 'Liberation Mono', monospace;
                position: relative;
                margin: 1.5em 0;
                border: 1px solid var(--mdcb-border);
                border-radius: var(--mdcb-radius);
                background: var(--mdcb-bg);
                box-shadow: var(--mdcb-shadow);
                overflow: hidden;
                -webkit-text-size-adjust: 100%;
                text-size-adjust: 100%;
                transition: border-color 0.2s ease, box-shadow 0.2s ease;
            }

            /* 自动模式：跟随系统深色偏好 */
            @media (prefers-color-scheme: dark) {
                .md-code-block.theme-auto,
                .md-code-block[data-theme-mode=\"auto\"] {
                    {$dark_vars}
                }
            }

            /* 自动模式：兼容常见 WordPress 暗黑模式切换类 */
            html.dark .md-code-block.theme-auto,
            html.dark-mode .md-code-block.theme-auto,
            html[data-theme=\"dark\"] .md-code-block.theme-auto,
            html[data-color-scheme=\"dark\"] .md-code-block.theme-auto,
            html[data-bs-theme=\"dark\"] .md-code-block.theme-auto,
            body.dark .md-code-block.theme-auto,
            body.dark-mode .md-code-block.theme-auto,
            body.night-mode .md-code-block.theme-auto,
            .dark-theme .md-code-block.theme-auto {
                {$dark_vars}
            }

            html.light .md-code-block.theme-auto,
            html[data-theme=\"light\"] .md-code-block.theme-auto,
            html[data-color-scheme=\"light\"] .md-code-block.theme-auto,
            html[data-bs-theme=\"light\"] .md-code-block.theme-auto,
            body.light .md-code-block.theme-auto,
            body.light-mode .md-code-block.theme-auto {
                {$light_vars}
            }

            /* 显式强制主题模式（最高优先级） */
            .md-code-block.theme-dark,
            .md-code-block[data-theme-mode=\"dark\"] {
                {$dark_vars}
            }
            .md-code-block.theme-light,
            .md-code-block[data-theme-mode=\"light\"] {
                {$light_vars}
            }

            /* 顶部工具栏 */
            .md-code-block .code-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                padding: 8px 14px;
                min-height: 40px;
                box-sizing: border-box;
                background: var(--mdcb-header-bg);
                border-bottom: 1px solid var(--mdcb-border);
                color: var(--mdcb-muted);
                user-select: none;
                -webkit-user-select: none;
            }

            .md-code-block .code-title {
                display: inline-flex;
                align-items: center;
                min-width: 0;
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', sans-serif;
                font-size: 12.5px;
                font-weight: 600;
                letter-spacing: 0.02em;
                color: var(--mdcb-muted);
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            /* 可选 macOS 三色窗口圆点（纯 CSS 实现，不增加 DOM 节点） */
            .md-code-block.has-mac-dots .code-title {
                position: relative;
                padding-left: 52px;
            }
            .md-code-block.has-mac-dots .code-title::before {
                content: '';
                position: absolute;
                left: 0;
                top: 50%;
                transform: translateY(-50%);
                width: 10px;
                height: 10px;
                border-radius: 50%;
                background: #ff5f56;
                box-shadow: 16px 0 0 #ffbd2e, 32px 0 0 #27c93f;
                opacity: 0.92;
            }

            /* 按钮组 */
            .md-code-block .code-controls {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                flex-shrink: 0;
            }

            .md-code-block .toggle-btn,
            .md-code-block .copy-code-btn,
            .md-code-block .collapse-code-btn {
                appearance: none;
                -webkit-appearance: none;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 4px;
                margin: 0;
                padding: 4px 9px;
                border: 1px solid transparent;
                border-radius: 6px;
                background: transparent;
                color: var(--mdcb-muted);
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                font-size: 12px;
                font-weight: 500;
                line-height: 1.4;
                cursor: pointer;
                white-space: nowrap;
                transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease, transform 0.1s ease;
            }

            .md-code-block .collapse-code-btn {
                min-width: 26px;
                padding: 4px 6px;
                font-size: 14px;
                font-weight: 600;
                line-height: 1.2;
            }

            .md-code-block .toggle-btn:hover,
            .md-code-block .copy-code-btn:hover,
            .md-code-block .collapse-code-btn:hover {
                background: var(--mdcb-btn-hover);
                color: var(--mdcb-text);
            }

            .md-code-block .toggle-btn:active,
            .md-code-block .copy-code-btn:active,
            .md-code-block .collapse-code-btn:active {
                transform: scale(0.96);
            }

            .md-code-block .toggle-btn:focus-visible,
            .md-code-block .copy-code-btn:focus-visible,
            .md-code-block .collapse-code-btn:focus-visible,
            .md-code-block .code-container:focus-visible {
                outline: 2px solid var(--mdcb-accent);
                outline-offset: -2px;
            }

            .md-code-block .toggle-btn.active {
                background: var(--mdcb-btn-active);
                color: var(--mdcb-accent);
            }

            .md-code-block .copy-code-btn.copied {
                color: var(--mdcb-success);
                background: var(--mdcb-btn-hover);
            }

            /* 轻量 SVG Mask 图标（兼容外部 JS 修改 textContent） */
            .md-code-block .wrap-toggle::before,
            .md-code-block .line-toggle::before,
            .md-code-block .copy-code-btn::before {
                content: '';
                display: inline-block;
                width: 13px;
                height: 13px;
                flex-shrink: 0;
                background-color: currentColor;
                -webkit-mask-repeat: no-repeat;
                mask-repeat: no-repeat;
                -webkit-mask-position: center;
                mask-position: center;
                -webkit-mask-size: contain;
                mask-size: contain;
            }
            .md-code-block .wrap-toggle::before {
                -webkit-mask-image: {$icon_wrap};
                mask-image: {$icon_wrap};
            }
            .md-code-block .line-toggle::before {
                -webkit-mask-image: {$icon_line};
                mask-image: {$icon_line};
            }
            .md-code-block .copy-code-btn::before {
                -webkit-mask-image: {$icon_copy};
                mask-image: {$icon_copy};
            }
            .md-code-block .copy-code-btn.copied::before {
                -webkit-mask-image: {$icon_check};
                mask-image: {$icon_check};
            }

            /* 代码容器与排版（使用整数像素行高与统一盒模型，彻底消除行号累计偏移） */
            .md-code-block .code-container {
                position: relative !important;
                display: block;
                margin: 0 !important;
                padding: var(--mdcb-pad-y) 18px !important;
                box-sizing: border-box !important;
                border: 0;
                border-radius: 0;
                background: var(--mdcb-bg);
                color: var(--mdcb-text);
                font-family: var(--mdcb-font-mono) !important;
                font-size: var(--mdcb-font-size) !important;
                line-height: var(--mdcb-line-height) !important;
                tab-size: 4;
                -moz-tab-size: 4;
                overscroll-behavior-x: contain;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: thin;
                scrollbar-color: var(--mdcb-scrollbar) transparent;
            }

            .md-code-block.wrap-enabled .code-container {
                white-space: pre-wrap !important;
                word-break: normal !important;
                overflow-wrap: break-word !important;
            }
            .md-code-block:not(.wrap-enabled) .code-container {
                white-space: pre !important;
                word-break: normal !important;
                overflow-wrap: normal !important;
                overflow-x: auto;
            }

            .md-code-block.line-numbers .code-container {
                padding-left: var(--mdcb-code-pl) !important;
            }

            {$max_height_css}

            .md-code-block .code-container::-webkit-scrollbar {
                width: 8px;
                height: 8px;
            }
            .md-code-block .code-container::-webkit-scrollbar-track {
                background: transparent;
            }
            .md-code-block .code-container::-webkit-scrollbar-thumb {
                background: var(--mdcb-scrollbar);
                border-radius: 999px;
                border: 2px solid transparent;
                background-clip: padding-box;
            }

            .md-code-block .code-container > code,
            .md-code-block .code-container code[class*=\"language-\"],
            .md-code-block .code-container pre[class*=\"language-\"] {
                position: static !important;
                display: block !important;
                width: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                border: 0 !important;
                background: transparent;
                color: var(--mdcb-text);
                font-family: inherit !important;
                font-size: inherit !important;
                line-height: inherit !important;
                white-space: inherit !important;
                word-break: inherit !important;
                overflow-wrap: inherit !important;
                text-shadow: none;
            }

            .md-code-block .code-container ::selection {
                background: var(--mdcb-selection);
            }

            /* 行号栏几何对齐与着色（与 .code-container 共享完全一致的顶部内边距、字体与整数像素行高） */
            .md-code-block:not(.line-numbers) .line-numbers-rows {
                display: none !important;
            }
            .md-code-block.line-numbers .line-numbers-rows {
                display: block !important;
                position: absolute !important;
                top: 0 !important;
                left: 0 !important;
                bottom: auto !important;
                min-height: 100% !important;
                width: var(--mdcb-gutter-w) !important;
                margin: 0 !important;
                padding: var(--mdcb-pad-y) 0 !important;
                border: 0 !important;
                border-right: 1px solid var(--mdcb-border) !important;
                box-sizing: border-box !important;
                color: var(--mdcb-gutter-text);
                background: var(--mdcb-gutter-bg);
                font-family: inherit !important;
                font-size: inherit !important;
                line-height: inherit !important;
                font-variant-numeric: tabular-nums;
                letter-spacing: normal !important;
                text-align: right !important;
                pointer-events: none;
                user-select: none;
                -webkit-user-select: none;
            }
            .md-code-block.line-numbers .line-numbers-rows > * {
                display: block !important;
                margin: 0 !important;
                padding: 0 0.65em 0 0 !important;
                border: 0 !important;
                box-sizing: border-box !important;
                font-family: inherit !important;
                font-size: inherit !important;
                line-height: inherit !important;
                text-align: right !important;
            }
            .md-code-block.line-numbers .line-numbers-rows > *::before {
                font-family: inherit !important;
                font-size: inherit !important;
                line-height: inherit !important;
                margin: 0 !important;
                padding: 0 !important;
                border: 0 !important;
            }

            /* 语法高亮 Token 统一映射（清除 Prism 默认白底背景块，确保深色模式纯净） */
            .md-code-block .code-container .token {
                background: transparent;
            }
            .md-code-block .code-container .token.comment,
            .md-code-block .code-container .token.prolog,
            .md-code-block .code-container .token.doctype,
            .md-code-block .code-container .token.cdata {
                color: var(--mdcb-tok-comment);
                font-style: italic;
            }
            .md-code-block .code-container .token.punctuation {
                color: var(--mdcb-tok-punct);
            }
            .md-code-block .code-container .token.property,
            .md-code-block .code-container .token.tag,
            .md-code-block .code-container .token.boolean,
            .md-code-block .code-container .token.number,
            .md-code-block .code-container .token.constant,
            .md-code-block .code-container .token.symbol,
            .md-code-block .code-container .token.deleted {
                color: var(--mdcb-tok-prop);
            }
            .md-code-block .code-container .token.selector,
            .md-code-block .code-container .token.attr-name,
            .md-code-block .code-container .token.string,
            .md-code-block .code-container .token.char,
            .md-code-block .code-container .token.builtin,
            .md-code-block .code-container .token.inserted {
                color: var(--mdcb-tok-string);
            }
            .md-code-block .code-container .token.operator,
            .md-code-block .code-container .token.entity,
            .md-code-block .code-container .token.url {
                color: var(--mdcb-tok-op);
                background: transparent;
            }
            .md-code-block .code-container .token.atrule,
            .md-code-block .code-container .token.attr-value,
            .md-code-block .code-container .token.keyword {
                color: var(--mdcb-tok-keyword);
            }
            .md-code-block .code-container .token.function,
            .md-code-block .code-container .token.function-name {
                color: var(--mdcb-tok-func);
            }
            .md-code-block .code-container .token.class-name {
                color: var(--mdcb-tok-class);
            }
            .md-code-block .code-container .token.regex,
            .md-code-block .code-container .token.important,
            .md-code-block .code-container .token.variable {
                color: var(--mdcb-tok-regex);
            }
            .md-code-block .code-container .token.important,
            .md-code-block .code-container .token.bold {
                font-weight: 600;
            }
            .md-code-block .code-container .token.italic {
                font-style: italic;
            }

            /* 移动端响应式优化 */
            @media (max-width: 640px) {
                .md-code-block {
                    border-radius: 8px;
                    margin: 1.2em 0;
                }
                .md-code-block .code-header {
                    padding: 7px 10px;
                    gap: 8px;
                }
                .md-code-block.has-mac-dots .code-title {
                    padding-left: 44px;
                }
                .md-code-block.has-mac-dots .code-title::before {
                    width: 8px;
                    height: 8px;
                    box-shadow: 13px 0 0 #ffbd2e, 26px 0 0 #27c93f;
                }
                .md-code-block .toggle-btn,
                .md-code-block .copy-code-btn {
                    padding: 4px 7px;
                    font-size: 11.5px;
                }
                .md-code-block .code-container {
                    --mdcb-font-size: {$mobile_font_size}px;
                    --mdcb-line-height: {$mobile_lh_px}px;
                }
            }

            /* 尊重系统减弱动效偏好 */
            @media (prefers-reduced-motion: reduce) {
                .md-code-block,
                .md-code-block .toggle-btn,
                .md-code-block .copy-code-btn,
                .md-code-block .collapse-code-btn {
                    transition: none !important;
                }
            }

            /* 打印样式优化 */
            @media print {
                .md-code-block {
                    box-shadow: none !important;
                    border: 1px solid #ccc !important;
                    background: #fff !important;
                    break-inside: avoid;
                }
                .md-code-block .code-header {
                    background: #f5f5f5 !important;
                    border-bottom: 1px solid #ddd !important;
                }
                .md-code-block .code-controls {
                    display: none !important;
                }
                .md-code-block .code-container {
                    max-height: none !important;
                    overflow: visible !important;
                    white-space: pre-wrap !important;
                    word-break: break-word !important;
                    color: #000 !important;
                    background: #fff !important;
                }
            }
        ";
    }

    /**
     * 独立运行基础布局样式（仅在 assets/css/md-code-block.css 不存在时自动注入）
     */
    private function get_standalone_base_css() {
        return '
            .md-code-block.line-numbers .line-numbers-rows {
                counter-reset: linenumber;
            }
            .md-code-block.line-numbers .line-numbers-rows > span {
                counter-increment: linenumber;
            }
            .md-code-block.line-numbers .line-numbers-rows > span::before {
                content: counter(linenumber);
                display: block;
            }
            .md-code-block.collapsed .code-container {
                max-height: 160px;
                overflow: hidden;
            }
            .md-code-block.collapsed::after {
                content: "点击展开完整代码";
                position: absolute;
                left: 0;
                right: 0;
                bottom: 0;
                height: 56px;
                display: flex;
                align-items: flex-end;
                justify-content: center;
                padding-bottom: 10px;
                font-size: 12px;
                font-weight: 500;
                color: var(--mdcb-accent);
                background: linear-gradient(to bottom, transparent, var(--mdcb-bg) 72%);
                cursor: pointer;
                pointer-events: auto;
            }
        ';
    }

    /**
     * 行号对齐与自动换行高度同步引擎（兼容外部 md-code-block.js、Prism 及独立运行模式）
     */
    private function get_line_numbers_sync_js() {
        return <<<'JS'
(function () {
    'use strict';

    var observedBlocks = typeof WeakSet !== 'undefined' ? new WeakSet() : null;
    var blockObservers = typeof WeakMap !== 'undefined' ? new WeakMap() : null;
    var resizeObserver = null;
    var rafPending = false;
    var dirtyBlocks = [];

    function getCleanCodeText(codeEl) {
        if (!codeEl) return '';
        var clone = codeEl.cloneNode(true);
        var rows = clone.querySelectorAll('.line-numbers-rows');
        for (var i = 0; i < rows.length; i++) {
            rows[i].parentNode.removeChild(rows[i]);
        }
        return (clone.textContent || '').replace(/\r\n?/g, '\n');
    }

    function syncVerticalOffset(preEl, codeEl, rows) {
        var firstItem = rows.firstElementChild;
        if (!firstItem) return;
        rows.style.removeProperty('padding-top');
        var firstRect = firstItem.getBoundingClientRect();
        if (firstRect.height <= 0) return;
        var codeRect = codeEl.getBoundingClientRect();
        var delta = codeRect.top - firstRect.top;
        if (Math.abs(delta) > 0.5 && Math.abs(delta) < 64) {
            var basePad = parseFloat(window.getComputedStyle(rows).paddingTop) || 0;
            rows.style.setProperty('padding-top', Math.max(0, basePad + delta) + 'px', 'important');
        }
    }

    function syncBlock(block) {
        if (!block || !block.classList.contains('line-numbers')) return;

        var preEl = block.querySelector('.code-container');
        var codeEl = preEl ? preEl.querySelector('code') : null;
        if (!preEl || !codeEl) return;

        var rows = preEl.querySelector('.line-numbers-rows');
        if (!rows) return;

        try {
            var codeText = getCleanCodeText(codeEl);
            var lines = codeText === '' ? [''] : codeText.split('\n');
            var lineCount = lines.length;

            // 兼容纯文本换行形式的行号容器
            if (rows.children.length === 0 && rows.textContent && rows.textContent.trim() !== '') {
                var wrapFrag = document.createDocumentFragment();
                for (var k = 0; k < lineCount; k++) {
                    var spTxt = document.createElement('span');
                    spTxt.textContent = String(k + 1);
                    wrapFrag.appendChild(spTxt);
                }
                rows.textContent = '';
                rows.appendChild(wrapFrag);
            }

            // 校准行号节点数量，防止少行或多行
            var hasLiteralNumbers = rows.children.length > 0 && rows.children[0].textContent.trim() !== '';
            if (rows.children.length < lineCount) {
                var addFrag = document.createDocumentFragment();
                for (var a = rows.children.length; a < lineCount; a++) {
                    var spAdd = document.createElement('span');
                    if (hasLiteralNumbers) {
                        spAdd.textContent = String(a + 1);
                    }
                    addFrag.appendChild(spAdd);
                }
                rows.appendChild(addFrag);
            } else if (rows.children.length > lineCount) {
                while (rows.children.length > lineCount) {
                    rows.removeChild(rows.lastElementChild);
                }
            }

            // 超过 999 行自动拓宽行号栏避免数字溢出
            if (lineCount >= 1000) {
                block.style.setProperty('--mdcb-gutter-w', '4.1em');
                block.style.setProperty('--mdcb-code-pl', '4.9em');
            } else {
                block.style.removeProperty('--mdcb-gutter-w');
                block.style.removeProperty('--mdcb-code-pl');
            }

            var codeRect = codeEl.getBoundingClientRect();
            if (codeRect.width <= 0) return;

            var preStyle = window.getComputedStyle(preEl);
            var codeStyle = window.getComputedStyle(codeEl);
            var ws = codeStyle.whiteSpace || preStyle.whiteSpace || '';
            var isWrapped = (
                ws === 'pre-wrap' ||
                ws === 'pre-line' ||
                ws === 'break-spaces' ||
                block.classList.contains('wrap-enabled')
            );

            var rowItems = rows.children;

            if (!isWrapped) {
                for (var i = 0; i < rowItems.length; i++) {
                    rowItems[i].style.height = '';
                }
                syncVerticalOffset(preEl, codeEl, rows);
                return;
            }

            // 自动换行开启时，通过等宽同样式镜像容器一次性批量测算每条逻辑行的真实渲染高度
            var lh = parseFloat(codeStyle.lineHeight) || (parseFloat(codeStyle.fontSize) * 1.65) || 23;
            var mirror = document.createElement('div');
            mirror.setAttribute('aria-hidden', 'true');
            mirror.style.position = 'fixed';
            mirror.style.top = '-99999px';
            mirror.style.left = '-99999px';
            mirror.style.visibility = 'hidden';
            mirror.style.pointerEvents = 'none';
            mirror.style.boxSizing = 'border-box';
            mirror.style.width = codeRect.width + 'px';
            mirror.style.padding = '0';
            mirror.style.margin = '0';
            mirror.style.border = '0';
            mirror.style.fontFamily = codeStyle.fontFamily;
            mirror.style.fontSize = codeStyle.fontSize;
            mirror.style.fontWeight = codeStyle.fontWeight;
            mirror.style.fontStyle = codeStyle.fontStyle;
            mirror.style.lineHeight = codeStyle.lineHeight;
            mirror.style.letterSpacing = codeStyle.letterSpacing;
            mirror.style.wordSpacing = codeStyle.wordSpacing;
            mirror.style.tabSize = codeStyle.tabSize || preStyle.tabSize || '4';
            mirror.style.whiteSpace = ws;
            mirror.style.wordBreak = codeStyle.wordBreak;
            mirror.style.overflowWrap = codeStyle.overflowWrap;

            var mFrag = document.createDocumentFragment();
            for (var j = 0; j < lineCount; j++) {
                var lineDiv = document.createElement('div');
                lineDiv.textContent = lines[j] === '' ? '\u200b' : lines[j];
                mFrag.appendChild(lineDiv);
            }
            mirror.appendChild(mFrag);
            document.body.appendChild(mirror);

            var heights = new Array(lineCount);
            var mChildren = mirror.children;
            for (var m = 0; m < lineCount; m++) {
                var h = mChildren[m].getBoundingClientRect().height;
                var snapped = Math.max(1, Math.round(h / lh)) * lh;
                heights[m] = Math.abs(h - snapped) < 1.5 ? snapped : h;
            }
            document.body.removeChild(mirror);

            for (var w = 0; w < lineCount; w++) {
                rowItems[w].style.height = heights[w] + 'px';
            }

            syncVerticalOffset(preEl, codeEl, rows);
        } finally {
            // 同步清空本次校准自身产生的 DOM 变更记录，避免 MutationObserver 二次空转
            var mo = blockObservers ? blockObservers.get(block) : null;
            if (mo) mo.takeRecords();
        }
    }

    function scheduleSync(block) {
        if (!block) return;
        if (dirtyBlocks.indexOf(block) === -1) {
            dirtyBlocks.push(block);
        }
        if (rafPending) return;
        rafPending = true;
        window.requestAnimationFrame(function () {
            rafPending = false;
            var list = dirtyBlocks.slice();
            dirtyBlocks.length = 0;
            for (var i = 0; i < list.length; i++) {
                syncBlock(list[i]);
            }
        });
    }

    function observeBlock(block) {
        if (observedBlocks && observedBlocks.has(block)) return;
        if (observedBlocks) observedBlocks.add(block);

        var preEl = block.querySelector('.code-container');
        if (preEl && typeof ResizeObserver !== 'undefined') {
            if (!resizeObserver) {
                resizeObserver = new ResizeObserver(function (entries) {
                    for (var i = 0; i < entries.length; i++) {
                        var b = entries[i].target.closest('.md-code-block');
                        if (b) scheduleSync(b);
                    }
                });
            }
            resizeObserver.observe(preEl);
        }

        if (typeof MutationObserver !== 'undefined') {
            var mo = new MutationObserver(function () {
                scheduleSync(block);
            });
            mo.observe(block, {
                attributes: true,
                attributeFilter: ['class'],
                childList: true,
                subtree: true
            });
            if (blockObservers) blockObservers.set(block, mo);
        }

        scheduleSync(block);
    }

    function syncAll(root) {
        var scope = root || document;
        var blocks = scope.querySelectorAll('.md-code-block');
        for (var i = 0; i < blocks.length; i++) {
            observeBlock(blocks[i]);
            scheduleSync(blocks[i]);
        }
    }

    window.MDCodeBlockSyncLines = syncAll;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { syncAll(document); });
    } else {
        syncAll(document);
    }

    window.addEventListener('load', function () { syncAll(document); });
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(function () { syncAll(document); });
    }
    if (window.Prism && window.Prism.hooks) {
        window.Prism.hooks.add('complete', function (env) {
            if (env && env.element) {
                var b = env.element.closest('.md-code-block');
                if (b) scheduleSync(b);
            }
        });
    }
    document.addEventListener('pjax:complete', function () { syncAll(document); });
    document.addEventListener('pjax:end', function () { syncAll(document); });
})();
JS;
    }

    /**
     * 独立运行内置交互脚本（仅在 assets/js/md-code-block.js 不存在时注入，支持复制、换行、行号、折叠及 PJAX）
     */
    private function get_standalone_js() {
        return <<<'JS'
(function () {
    'use strict';

    function getCleanCodeText(codeEl) {
        if (!codeEl) return '';
        var clone = codeEl.cloneNode(true);
        var rows = clone.querySelectorAll('.line-numbers-rows');
        for (var i = 0; i < rows.length; i++) {
            rows[i].parentNode.removeChild(rows[i]);
        }
        return clone.textContent || '';
    }

    function ensureLineNumbers(block, preEl, codeEl) {
        if (!preEl || !codeEl) return;
        if (preEl.querySelector('.line-numbers-rows')) return;
        var text = getCleanCodeText(codeEl);
        var count = text ? text.split('\n').length : 1;
        var rows = document.createElement('span');
        rows.className = 'line-numbers-rows';
        rows.setAttribute('aria-hidden', 'true');
        var frag = document.createDocumentFragment();
        for (var i = 0; i < count; i++) {
            frag.appendChild(document.createElement('span'));
        }
        rows.appendChild(frag);
        preEl.appendChild(rows);
    }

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
    }

    function initBlock(block) {
        if (block.dataset.mdcbInit === '1') return;
        block.dataset.mdcbInit = '1';

        var preEl = block.querySelector('.code-container');
        var codeEl = preEl ? preEl.querySelector('code') : null;
        var wrapBtn = block.querySelector('.wrap-toggle');
        var lineBtn = block.querySelector('.line-toggle');
        var copyBtn = block.querySelector('.copy-code-btn');
        var collapseBtn = block.querySelector('.collapse-code-btn');

        if (window.Prism && typeof window.Prism.highlightElement === 'function' && codeEl && !codeEl.querySelector('.token')) {
            try {
                window.Prism.highlightElement(codeEl);
            } catch (e) {}
        }

        if (block.classList.contains('line-numbers')) {
            ensureLineNumbers(block, preEl, codeEl);
        }

        if (wrapBtn) {
            wrapBtn.addEventListener('click', function () {
                var enabled = block.classList.toggle('wrap-enabled');
                wrapBtn.classList.toggle('active', enabled);
                wrapBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
            });
        }

        if (lineBtn) {
            lineBtn.addEventListener('click', function () {
                var enabled = block.classList.toggle('line-numbers');
                if (enabled) ensureLineNumbers(block, preEl, codeEl);
                lineBtn.classList.toggle('active', enabled);
                lineBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
            });
        }

        if (copyBtn && codeEl) {
            var copyTimer = null;
            copyBtn.addEventListener('click', function () {
                var codeText = getCleanCodeText(codeEl);
                copyText(codeText).then(function () {
                    copyBtn.classList.add('copied');
                    copyBtn.textContent = '已复制';
                    copyBtn.setAttribute('aria-label', '代码已复制');
                    if (copyTimer) clearTimeout(copyTimer);
                    copyTimer = setTimeout(function () {
                        copyBtn.classList.remove('copied');
                        copyBtn.textContent = '复制';
                        copyBtn.setAttribute('aria-label', '复制代码');
                    }, 2000);
                }).catch(function () {
                    copyBtn.textContent = '复制失败';
                    if (copyTimer) clearTimeout(copyTimer);
                    copyTimer = setTimeout(function () {
                        copyBtn.textContent = '复制';
                    }, 2000);
                });
            });
        }

        if (collapseBtn) {
            collapseBtn.addEventListener('click', function () {
                setCollapsed(block, collapseBtn, !block.classList.contains('collapsed'));
            });
        }

        block.addEventListener('click', function (e) {
            if (block.classList.contains('collapsed') && e.target === block) {
                setCollapsed(block, collapseBtn, false);
            }
        });

        var autoCollapse = block.dataset.autoCollapse === 'true';
        var forceCollapse = block.dataset.forceCollapse === 'true';
        var threshold = parseInt(block.dataset.collapseThreshold || '20', 10);
        var lineCount = parseInt(block.dataset.lineCount || '0', 10);
        if (!lineCount && codeEl) {
            var raw = getCleanCodeText(codeEl);
            lineCount = raw ? raw.split('\n').length : 0;
        }
        if (forceCollapse || (autoCollapse && lineCount > threshold)) {
            setCollapsed(block, collapseBtn, true);
        }
    }

    function initAll(root) {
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
JS;
    }

    /**
     * 移除 WordPress 默认代码块样式（避免样式冲突与多余请求）
     */
    public function disable_default_code_block_styles() {
        $options = $this->get_options();
        if (!empty($options['enhance_core_code'])) {
            wp_dequeue_style('wp-block-code');
        }
    }

    /**
     * 后台编辑器样式（仅在文章编辑页且文件存在时加载）
     */
    public function enqueue_admin_assets($hook) {
        if (($hook === 'post.php' || $hook === 'post-new.php') && $this->asset_exists('assets/css/admin-editor.css')) {
            wp_enqueue_style(
                'md-code-block-admin',
                $this->plugin_url . 'assets/css/admin-editor.css',
                array(),
                $this->asset_version('assets/css/admin-editor.css')
            );
        }
    }

    /**
     * Gutenberg 编辑器支持（改用 wp-block-editor 消除 WP 5.8+ 弃用警告，并检查文件存在性）
     */
    public function enqueue_gutenberg_assets() {
        if ($this->asset_exists('assets/js/gutenberg-block.js')) {
            wp_enqueue_script(
                'md-code-block-gutenberg',
                $this->plugin_url . 'assets/js/gutenberg-block.js',
                array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n'),
                $this->asset_version('assets/js/gutenberg-block.js'),
                true
            );
        }

        if ($this->asset_exists('assets/css/gutenberg-block.css')) {
            wp_enqueue_style(
                'md-code-block-gutenberg-style',
                $this->plugin_url . 'assets/css/gutenberg-block.css',
                array(),
                $this->asset_version('assets/css/gutenberg-block.css')
            );
        }
    }

    /**
     * 为经典编辑器添加快捷标签
     */
    public function add_quicktags() {
        if (!wp_script_is('quicktags', 'done') && !wp_script_is('quicktags', 'enqueued')) {
            return;
        }
        $options      = $this->get_options();
        $default_lang = !empty($options['default_language']) ? sanitize_text_field($options['default_language']) : '';
        ?>
        <script type="text/javascript">
        if (typeof QTags !== 'undefined') {
            QTags.addButton('md_code', '代码', <?php echo wp_json_encode('[code lang="' . $default_lang . '"]'); ?>, '[/code]', '', '插入代码块', 100);
            QTags.addButton('md_code_php', 'PHP', '[code lang="php"]', '[/code]', '', '插入PHP代码', 101);
            QTags.addButton('md_code_js', 'JavaScript', '[code lang="javascript"]', '[/code]', '', '插入JS代码', 102);
            QTags.addButton('md_code_py', 'Python', '[code lang="python"]', '[/code]', '', '插入Python代码', 103);
            QTags.addButton('md_code_css', 'CSS', '[code lang="css"]', '[/code]', '', '插入CSS代码', 104);
            QTags.addButton('md_code_html', 'HTML', '[code lang="html"]', '[/code]', '', '插入HTML代码', 105);
            QTags.addButton('md_code_bash', 'Shell', '[code lang="bash"]', '[/code]', '', '插入Shell代码', 106);
        }
        </script>
        <?php
    }

    /**
     * 添加 TinyMCE 按钮
     */
    public function add_tinymce_buttons($buttons) {
        $buttons[] = 'md_code_button';
        return $buttons;
    }

    /**
     * 注册 TinyMCE 插件
     */
    public function add_tinymce_plugin($plugin_array) {
        $plugin_array['md_code_plugin'] = $this->plugin_url . 'assets/js/tinymce-plugin.js';
        return $plugin_array;
    }
}

/**
 * 现代化插件设置页面（内置实时外观预览与分组卡片）
 */
class Markdown_Code_Block_Settings {

    const PAGE_SLUG = 'md-code-block-settings';

    /** @var Markdown_Code_Block */
    private $plugin;

    public function __construct(Markdown_Code_Block $plugin) {
        $this->plugin = $plugin;
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_settings_page_assets'));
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
            self::PAGE_SLUG,
            array($this, 'render_settings_page')
        );
    }

    /**
     * 仅在当前插件设置页加载美观样式与实时预览脚本
     */
    public function enqueue_settings_page_assets($hook) {
        if ($hook !== 'settings_page_' . self::PAGE_SLUG) {
            return;
        }

        wp_register_style('mdcb-admin-settings', false, array(), Markdown_Code_Block::VERSION);
        wp_enqueue_style('mdcb-admin-settings');
        wp_add_inline_style('mdcb-admin-settings', $this->get_admin_css());

        wp_register_script('mdcb-admin-settings', false, array(), Markdown_Code_Block::VERSION, true);
        wp_enqueue_script('mdcb-admin-settings');
        wp_localize_script('mdcb-admin-settings', 'MDCBAdminSchemes', Markdown_Code_Block::get_color_schemes());
        wp_add_inline_script('mdcb-admin-settings', $this->get_admin_js());
    }

    /**
     * 注册设置项
     */
    public function register_settings() {
        register_setting(
            'md_code_block_settings_group',
            Markdown_Code_Block::OPTION_NAME,
            array(
                'type'              => 'array',
                'sanitize_callback' => array($this, 'sanitize_settings'),
                'default'           => Markdown_Code_Block::get_defaults(),
            )
        );
    }

    /**
     * 渲染现代化两栏设置页面（左侧分组卡片 + 右侧实时代码预览）
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            wp_die('您没有权限访问此设置页面。');
        }

        $options = $this->plugin->get_options(true);
        $schemes = Markdown_Code_Block::get_color_schemes();
        $opt     = Markdown_Code_Block::OPTION_NAME;
        ?>
        <div class="wrap mdcb-settings-wrap">
            <div class="mdcb-page-header">
                <div>
                    <h1>Markdown 代码块设置 <span class="mdcb-ver-badge">v<?php echo esc_html(Markdown_Code_Block::VERSION); ?></span></h1>
                    <p class="mdcb-subtitle">高性能、按需加载、支持自动暗黑与多套高颜值配色的 WordPress 代码块插件。</p>
                </div>
            </div>

            <div class="mdcb-layout">
                <form method="post" action="options.php" class="mdcb-main-col" id="mdcb-settings-form">
                    <?php settings_fields('md_code_block_settings_group'); ?>

                    <!-- 卡片一：外观与主题 -->
                    <div class="mdcb-card">
                        <div class="mdcb-card-head">
                            <h2>外观与主题</h2>
                            <p>调整代码块的配色、亮暗策略与阅读排版，右侧实时预览效果。</p>
                        </div>
                        <div class="mdcb-card-body">
                            <div class="mdcb-field">
                                <label class="mdcb-label" for="mdcb_theme_mode">主题模式</label>
                                <div class="mdcb-control">
                                    <select id="mdcb_theme_mode" name="<?php echo esc_attr($opt); ?>[theme_mode]">
                                        <option value="auto" <?php selected($options['theme_mode'], 'auto'); ?>>自动（跟随系统 / 主题暗黑模式）</option>
                                        <option value="light" <?php selected($options['theme_mode'], 'light'); ?>>始终浅色模式</option>
                                        <option value="dark" <?php selected($options['theme_mode'], 'dark'); ?>>始终深色模式</option>
                                    </select>
                                    <p class="description">自动模式同时响应系统 <code>prefers-color-scheme</code> 及常见 WordPress 主题暗黑切换类。</p>
                                </div>
                            </div>

                            <div class="mdcb-field">
                                <label class="mdcb-label" for="mdcb_color_scheme">配色方案</label>
                                <div class="mdcb-control">
                                    <select id="mdcb_color_scheme" name="<?php echo esc_attr($opt); ?>[color_scheme]">
                                        <?php foreach ($schemes as $key => $scheme) : ?>
                                            <option value="<?php echo esc_attr($key); ?>" <?php selected($options['color_scheme'], $key); ?>>
                                                <?php echo esc_html($scheme['label']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description">每套方案均内置精心调校的浅色与深色双套高对比度语法高亮配色。</p>
                                </div>
                            </div>

                            <div class="mdcb-field">
                                <span class="mdcb-label">窗口装饰圆点</span>
                                <div class="mdcb-control">
                                    <label class="mdcb-switch">
                                        <input type="checkbox" id="mdcb_show_mac_dots" name="<?php echo esc_attr($opt); ?>[show_mac_dots]" value="1" <?php checked(1, !empty($options['show_mac_dots'])); ?> />
                                        <span class="mdcb-slider"></span>
                                        <span class="mdcb-switch-text">在代码栏左上角显示 macOS 风格三色圆点</span>
                                    </label>
                                </div>
                            </div>

                            <div class="mdcb-field mdcb-field-inline-pair">
                                <div class="mdcb-sub-field">
                                    <label class="mdcb-label" for="mdcb_font_size">代码字号（px）</label>
                                    <div class="mdcb-control">
                                        <input type="number" id="mdcb_font_size" name="<?php echo esc_attr($opt); ?>[font_size]" value="<?php echo esc_attr(intval($options['font_size'])); ?>" min="12" max="18" step="1" class="small-text" />
                                        <p class="description">推荐 13–15 px，移动端自动微调 -1px。</p>
                                    </div>
                                </div>
                                <div class="mdcb-sub-field">
                                    <label class="mdcb-label" for="mdcb_max_height">最大高度（px）</label>
                                    <div class="mdcb-control">
                                        <input type="number" id="mdcb_max_height" name="<?php echo esc_attr($opt); ?>[max_height]" value="<?php echo esc_attr(intval($options['max_height'])); ?>" min="0" max="2000" step="20" class="small-text" />
                                        <p class="description">填 <code>0</code> 表示不限制高度，超出后显示细滚动条。</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 卡片二：显示与交互 -->
                    <div class="mdcb-card">
                        <div class="mdcb-card-head">
                            <h2>显示与交互</h2>
                            <p>控制代码块的默认语言与工具栏功能。</p>
                        </div>
                        <div class="mdcb-card-body">
                            <div class="mdcb-field">
                                <label class="mdcb-label" for="mdcb_default_language">默认编程语言</label>
                                <div class="mdcb-control">
                                    <input type="text" id="mdcb_default_language" list="mdcb_lang_suggestions" name="<?php echo esc_attr($opt); ?>[default_language]" value="<?php echo esc_attr($options['default_language']); ?>" class="regular-text" placeholder="留空表示纯文本，例如：php, javascript, python" />
                                    <datalist id="mdcb_lang_suggestions">
                                        <option value="php"></option>
                                        <option value="javascript"></option>
                                        <option value="typescript"></option>
                                        <option value="python"></option>
                                        <option value="html"></option>
                                        <option value="css"></option>
                                        <option value="bash"></option>
                                        <option value="sql"></option>
                                        <option value="json"></option>
                                        <option value="yaml"></option>
                                        <option value="go"></option>
                                        <option value="rust"></option>
                                        <option value="java"></option>
                                        <option value="cpp"></option>
                                        <option value="nginx"></option>
                                    </datalist>
                                    <p class="description">当代码块未指定语言时自动使用该语言进行语法高亮（支持常见缩写如 <code>js</code>、<code>py</code>、<code>sh</code>、<code>yml</code>）。</p>
                                </div>
                            </div>

                            <div class="mdcb-field">
                                <span class="mdcb-label">默认自动换行</span>
                                <div class="mdcb-control">
                                    <label class="mdcb-switch">
                                        <input type="checkbox" id="mdcb_wrap_default" name="<?php echo esc_attr($opt); ?>[wrap_default]" value="1" <?php checked(1, !empty($options['wrap_default'])); ?> />
                                        <span class="mdcb-slider"></span>
                                        <span class="mdcb-switch-text">默认开启代码自动换行（读者仍可点击按钮切换）</span>
                                    </label>
                                </div>
                            </div>

                            <div class="mdcb-field">
                                <span class="mdcb-label">显示行号</span>
                                <div class="mdcb-control">
                                    <label class="mdcb-switch">
                                        <input type="checkbox" id="mdcb_show_line_numbers" name="<?php echo esc_attr($opt); ?>[show_line_numbers]" value="1" <?php checked(1, !empty($options['show_line_numbers'])); ?> />
                                        <span class="mdcb-slider"></span>
                                        <span class="mdcb-switch-text">默认在代码块左侧显示行号</span>
                                    </label>
                                </div>
                            </div>

                            <div class="mdcb-field">
                                <span class="mdcb-label">显示复制按钮</span>
                                <div class="mdcb-control">
                                    <label class="mdcb-switch">
                                        <input type="checkbox" id="mdcb_show_copy_button" name="<?php echo esc_attr($opt); ?>[show_copy_button]" value="1" <?php checked(1, !empty($options['show_copy_button'])); ?> />
                                        <span class="mdcb-slider"></span>
                                        <span class="mdcb-switch-text">显示一键复制按钮（支持 HTTPS 与 HTTP 兼容复制）</span>
                                    </label>
                                </div>
                            </div>

                            <div class="mdcb-field">
                                <span class="mdcb-label">显示折叠按钮</span>
                                <div class="mdcb-control">
                                    <label class="mdcb-switch">
                                        <input type="checkbox" id="mdcb_show_collapse_button" name="<?php echo esc_attr($opt); ?>[show_collapse_button]" value="1" <?php checked(1, !empty($options['show_collapse_button'])); ?> />
                                        <span class="mdcb-slider"></span>
                                        <span class="mdcb-switch-text">允许读者手动折叠与展开代码块</span>
                                    </label>
                                </div>
                            </div>

                            <div class="mdcb-field">
                                <span class="mdcb-label">自动折叠长代码</span>
                                <div class="mdcb-control">
                                    <label class="mdcb-switch">
                                        <input type="checkbox" id="mdcb_auto_collapse" name="<?php echo esc_attr($opt); ?>[auto_collapse]" value="1" <?php checked(1, !empty($options['auto_collapse'])); ?> />
                                        <span class="mdcb-slider"></span>
                                        <span class="mdcb-switch-text">自动折叠超过指定行数的长代码块（将自动显示折叠按钮）</span>
                                    </label>
                                </div>
                            </div>

                            <div class="mdcb-field" id="mdcb_threshold_row">
                                <label class="mdcb-label" for="mdcb_collapse_threshold">折叠阈值（行数）</label>
                                <div class="mdcb-control">
                                    <input type="number" id="mdcb_collapse_threshold" name="<?php echo esc_attr($opt); ?>[collapse_threshold]" value="<?php echo esc_attr(intval($options['collapse_threshold'])); ?>" min="5" max="200" step="1" class="small-text" />
                                    <p class="description">范围 5–200 行，超过此行数时自动折叠。</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 卡片三：性能与兼容 -->
                    <div class="mdcb-card">
                        <div class="mdcb-card-head">
                            <h2>性能与兼容</h2>
                            <p>优化全站页面加载速度并管理内容解析范围。</p>
                        </div>
                        <div class="mdcb-card-body">
                            <div class="mdcb-field">
                                <span class="mdcb-label">按需加载前端资源</span>
                                <div class="mdcb-control">
                                    <label class="mdcb-switch">
                                        <input type="checkbox" id="mdcb_lazy_load" name="<?php echo esc_attr($opt); ?>[lazy_load]" value="1" <?php checked(1, !empty($options['lazy_load'])); ?> />
                                        <span class="mdcb-slider"></span>
                                        <span class="mdcb-switch-text">仅在包含代码块的页面加载 CSS 与 JS（推荐，提升无代码页面加载速度）</span>
                                    </label>
                                    <p class="description">如果你的主题启用了无刷新 PJAX 局部跳转且首页不含代码块，可关闭此项以保证跳转后样式立即可用。</p>
                                </div>
                            </div>

                            <div class="mdcb-field">
                                <span class="mdcb-label">接管 Gutenberg 代码块</span>
                                <div class="mdcb-control">
                                    <label class="mdcb-switch">
                                        <input type="checkbox" name="<?php echo esc_attr($opt); ?>[enhance_core_code]" value="1" <?php checked(1, !empty($options['enhance_core_code'])); ?> />
                                        <span class="mdcb-slider"></span>
                                        <span class="mdcb-switch-text">自动美化 WordPress 默认 <code>core/code</code> 区块与旧版 <code>wp-block-code</code></span>
                                    </label>
                                </div>
                            </div>

                            <div class="mdcb-field">
                                <span class="mdcb-label">中文标签解析</span>
                                <div class="mdcb-control">
                                    <label class="mdcb-switch">
                                        <input type="checkbox" name="<?php echo esc_attr($opt); ?>[enable_cn_code_tag]" value="1" <?php checked(1, !empty($options['enable_cn_code_tag'])); ?> />
                                        <span class="mdcb-slider"></span>
                                        <span class="mdcb-switch-text">启用 <code>&lt;代码 lang="php"&gt;...&lt;/代码&gt;</code> 自定义标签解析</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mdcb-submit-bar">
                        <?php submit_button('保存设置', 'primary large', 'submit', false); ?>
                    </div>
                </form>

                <!-- 右侧：实时预览 & 用法速查 -->
                <aside class="mdcb-side-col">
                    <div class="mdcb-card mdcb-sticky-card">
                        <div class="mdcb-card-head mdcb-preview-head">
                            <div>
                                <h2>实时预览</h2>
                                <p>所见即所得，点击预览按钮可体验交互</p>
                            </div>
                            <button type="button" class="button button-small" id="mdcb-preview-mode-toggle" title="仅用于预览自动模式下的浅色/深色效果">切换亮/暗预览</button>
                        </div>
                        <div class="mdcb-card-body mdcb-preview-stage" id="mdcb-preview-stage">
                            <div class="mdcb-pv-block" id="mdcb-pv-block">
                                <div class="mdcb-pv-header">
                                    <span class="mdcb-pv-title" id="mdcb-pv-title">
                                        <span class="mdcb-pv-dots" id="mdcb-pv-dots"><i></i><i></i><i></i></span>
                                        <span>demo.php</span>
                                    </span>
                                    <span class="mdcb-pv-controls">
                                        <span class="mdcb-pv-btn" id="mdcb-pv-wrap">换行</span>
                                        <span class="mdcb-pv-btn" id="mdcb-pv-line">行号</span>
                                        <span class="mdcb-pv-btn" id="mdcb-pv-copy">复制</span>
                                        <span class="mdcb-pv-btn" id="mdcb-pv-collapse">−</span>
                                    </span>
                                </div>
                                <div class="mdcb-pv-body" id="mdcb-pv-body">
                                    <div class="mdcb-pv-gutter" id="mdcb-pv-gutter">1<br>2<br>3<br>4<br>5<br>6</div>
                                    <pre class="mdcb-pv-pre" id="mdcb-pv-pre"><span class="t-comment">// 高性能 WordPress 代码高亮示例</span>
<span class="t-kw">function</span> <span class="t-fn">render_greeting</span>(<span class="t-prop">$name</span> = <span class="t-str">'WordPress'</span>) {
    <span class="t-prop">$count</span> = <span class="t-prop">42</span>;
    <span class="t-kw">if</span> (<span class="t-prop">$count</span> <span class="t-op">&gt;</span> <span class="t-prop">0</span>) {
        <span class="t-kw">return</span> <span class="t-fn">sprintf</span>(<span class="t-str">'Hello, %s!'</span>, <span class="t-prop">$name</span>);
    }
}</pre>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mdcb-card">
                        <div class="mdcb-card-head">
                            <h2>语法速查</h2>
                            <p>支持单块级覆盖参数，建议在区块「简码」或经典「文本」模式插入。</p>
                        </div>
                        <div class="mdcb-card-body mdcb-cheatsheet">
                            <p><strong>1. 短代码（支持自定义标题与单块覆盖）：</strong></p>
                            <code>[code lang="php" title="app.php" line="1" wrap="1"]...[/code]</code>
                            <p><strong>2. 强制初始折叠 / 高亮指定行：</strong></p>
                            <code>[code lang="js" collapse="1" highlight="2,5-7"]...[/code]</code>
                            <p><strong>3. 中文标签：</strong></p>
                            <code>&lt;代码 lang="python" title="main.py"&gt;...&lt;/代码&gt;</code>
                            <p><strong>4. Gutenberg 代码块：</strong></p>
                            <p class="description">直接插入「代码」块即可自动接管；在右侧「附加 CSS 类」填入 <code>language-python</code> 即可指定语言。</p>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
        <?php
    }

    /**
     * 后台设置页 CSS
     */
    private function get_admin_css() {
        return '
            .mdcb-settings-wrap { max-width: 1220px; margin-top: 16px; }
            .mdcb-page-header { margin-bottom: 20px; }
            .mdcb-page-header h1 { display: flex; align-items: center; gap: 10px; font-weight: 600; margin: 0 0 6px; padding: 0; }
            .mdcb-ver-badge { font-size: 12px; font-weight: 600; padding: 2px 8px; border-radius: 999px; background: #e8f0fe; color: #1967d2; }
            .mdcb-subtitle { margin: 0; color: #646970; font-size: 13.5px; }
            .mdcb-layout { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(320px, 0.95fr); gap: 20px; align-items: start; }
            @media (max-width: 980px) { .mdcb-layout { grid-template-columns: 1fr; } }
            .mdcb-card { background: #fff; border: 1px solid #dcdcde; border-radius: 10px; box-shadow: 0 1px 2px rgba(0,0,0,0.03); margin-bottom: 18px; overflow: hidden; }
            .mdcb-sticky-card { position: sticky; top: 46px; }
            .mdcb-card-head { padding: 16px 20px; border-bottom: 1px solid #f0f0f1; }
            .mdcb-card-head h2 { margin: 0 0 4px; font-size: 15px; font-weight: 600; color: #1d2327; }
            .mdcb-card-head p { margin: 0; font-size: 12.5px; color: #646970; }
            .mdcb-preview-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
            .mdcb-card-body { padding: 16px 20px; }
            .mdcb-field { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 12px 16px; align-items: start; padding: 11px 0; border-bottom: 1px solid #f6f7f7; }
            .mdcb-field:last-child { border-bottom: 0; padding-bottom: 4px; }
            .mdcb-field:first-child { padding-top: 2px; }
            .mdcb-field-inline-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
            .mdcb-sub-field { display: flex; flex-direction: column; gap: 6px; }
            .mdcb-label { font-weight: 600; font-size: 13px; color: #1d2327; padding-top: 4px; }
            .mdcb-control select, .mdcb-control input[type="text"] { max-width: 100%; }
            .mdcb-control .description { margin-top: 5px; font-size: 12px; color: #646970; }
            @media (max-width: 640px) {
                .mdcb-field, .mdcb-field-inline-pair { grid-template-columns: 1fr; }
                .mdcb-label { padding-top: 0; }
            }
            /* 现代化开关 */
            .mdcb-switch { position: relative; display: inline-flex; align-items: flex-start; gap: 10px; cursor: pointer; user-select: none; }
            .mdcb-switch input { position: absolute; opacity: 0; width: 0; height: 0; }
            .mdcb-slider { position: relative; flex-shrink: 0; width: 38px; height: 22px; background: #c3c4c7; border-radius: 999px; transition: background-color 0.2s ease; margin-top: 1px; }
            .mdcb-slider::after { content: ""; position: absolute; left: 3px; top: 3px; width: 16px; height: 16px; background: #fff; border-radius: 50%; box-shadow: 0 1px 2px rgba(0,0,0,0.2); transition: transform 0.2s ease; }
            .mdcb-switch input:checked + .mdcb-slider { background: #2271b1; }
            .mdcb-switch input:checked + .mdcb-slider::after { transform: translateX(16px); }
            .mdcb-switch input:focus-visible + .mdcb-slider { outline: 2px solid #2271b1; outline-offset: 2px; }
            .mdcb-switch-text { font-size: 13px; line-height: 1.5; color: #1d2327; }
            .mdcb-submit-bar { margin-top: 6px; }
            /* 实时预览组件 */
            .mdcb-preview-stage { padding: 18px; background: #f6f7f7; transition: background-color 0.2s ease; }
            .mdcb-preview-stage.is-dark-stage { background: #10141b; }
            .mdcb-pv-block { border-radius: 10px; overflow: hidden; border: 1px solid #d0d7de; box-shadow: 0 2px 10px rgba(0,0,0,0.06); }
            .mdcb-pv-header { display: flex; align-items: center; justify-content: space-between; padding: 8px 12px; border-bottom: 1px solid #d0d7de; font-size: 12px; }
            .mdcb-pv-title { display: inline-flex; align-items: center; gap: 10px; font-weight: 600; }
            .mdcb-pv-dots { display: inline-flex; gap: 5px; }
            .mdcb-pv-dots i { display: inline-block; width: 9px; height: 9px; border-radius: 50%; font-style: normal; }
            .mdcb-pv-dots i:nth-child(1) { background: #ff5f56; }
            .mdcb-pv-dots i:nth-child(2) { background: #ffbd2e; }
            .mdcb-pv-dots i:nth-child(3) { background: #27c93f; }
            .mdcb-pv-controls { display: inline-flex; gap: 4px; }
            .mdcb-pv-btn { padding: 2px 7px; border-radius: 5px; font-size: 11px; font-weight: 500; cursor: pointer; user-select: none; transition: opacity 0.15s ease; }
            .mdcb-pv-btn:hover { opacity: 0.85; }
            .mdcb-pv-body { display: flex; overflow-x: auto; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; line-height: 1.65; transition: max-height 0.2s ease; }
            .mdcb-pv-body.is-collapsed { max-height: 76px; overflow: hidden; }
            .mdcb-pv-gutter { padding: 14px 10px; text-align: right; user-select: none; border-right: 1px solid transparent; flex-shrink: 0; }
            .mdcb-pv-pre { margin: 0; padding: 14px 16px; flex: 1; background: transparent; border: 0; font-family: inherit; font-size: inherit; line-height: inherit; }
            .mdcb-cheatsheet p { margin: 0 0 6px; font-size: 12.5px; }
            .mdcb-cheatsheet code { display: block; padding: 8px 10px; margin: 0 0 12px; border-radius: 6px; background: #f6f7f7; font-size: 12px; overflow-x: auto; }
            .mdcb-cheatsheet .description code { display: inline; padding: 1px 4px; margin: 0; }
        ';
    }

    /**
     * 后台设置页实时预览脚本
     */
    private function get_admin_js() {
        return <<<'JS'
(function () {
    'use strict';
    if (typeof MDCBAdminSchemes === 'undefined') return;

    var previewDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;

    function el(id) { return document.getElementById(id); }

    function syncThresholdState() {
        var autoEl = el('mdcb_auto_collapse');
        var row = el('mdcb_threshold_row');
        var input = el('mdcb_collapse_threshold');
        if (!autoEl || !row || !input) return;
        row.style.opacity = autoEl.checked ? '1' : '0.5';
        input.readOnly = !autoEl.checked;
    }

    function updatePreview() {
        var mode = el('mdcb_theme_mode').value;
        var schemeKey = el('mdcb_color_scheme').value;
        var scheme = MDCBAdminSchemes[schemeKey] || MDCBAdminSchemes.github;
        var isDark = mode === 'dark' || (mode === 'auto' && previewDark);
        var p = isDark ? scheme.dark : scheme.light;

        var stage = el('mdcb-preview-stage');
        var block = el('mdcb-pv-block');
        var header = block.querySelector('.mdcb-pv-header');
        var body = el('mdcb-pv-body');
        var gutter = el('mdcb-pv-gutter');
        var pre = el('mdcb-pv-pre');
        var dots = el('mdcb-pv-dots');
        var wrapBtn = el('mdcb-pv-wrap');
        var lineBtn = el('mdcb-pv-line');
        var copyBtn = el('mdcb-pv-copy');
        var collapseBtn = el('mdcb-pv-collapse');

        stage.classList.toggle('is-dark-stage', isDark);

        block.style.borderColor = p.border;
        block.style.background = p.bg;
        header.style.background = p.header_bg;
        header.style.borderBottomColor = p.border;
        header.style.color = p.muted;

        body.style.background = p.bg;
        body.style.color = p.text;
        body.style.fontSize = Math.max(12, Math.min(18, parseInt(el('mdcb_font_size').value || '14', 10))) + 'px';

        gutter.style.background = p.gutter_bg;
        gutter.style.color = p.gutter_text;
        gutter.style.borderRightColor = p.border;
        gutter.style.display = el('mdcb_show_line_numbers').checked ? 'block' : 'none';

        dots.style.display = el('mdcb_show_mac_dots').checked ? 'inline-flex' : 'none';

        var wrapOn = el('mdcb_wrap_default').checked;
        var lineOn = el('mdcb_show_line_numbers').checked;
        pre.style.whiteSpace = wrapOn ? 'pre-wrap' : 'pre';

        [wrapBtn, lineBtn, copyBtn, collapseBtn].forEach(function (btn) {
            btn.style.background = 'transparent';
            btn.style.color = p.muted;
        });
        if (wrapOn) {
            wrapBtn.style.background = p.btn_active;
            wrapBtn.style.color = p.accent;
        }
        if (lineOn) {
            lineBtn.style.background = p.btn_active;
            lineBtn.style.color = p.accent;
        }

        copyBtn.style.display = el('mdcb_show_copy_button').checked ? 'inline-block' : 'none';
        var showCollapse = el('mdcb_show_collapse_button').checked || el('mdcb_auto_collapse').checked;
        collapseBtn.style.display = showCollapse ? 'inline-block' : 'none';

        var map = {
            '.t-comment': p.tok_comment,
            '.t-kw': p.tok_keyword,
            '.t-fn': p.tok_func,
            '.t-prop': p.tok_prop,
            '.t-str': p.tok_string,
            '.t-op': p.tok_op
        };
        Object.keys(map).forEach(function (sel) {
            var nodes = pre.querySelectorAll(sel);
            for (var i = 0; i < nodes.length; i++) {
                nodes[i].style.color = map[sel];
            }
        });

        var toggleBtn = el('mdcb-preview-mode-toggle');
        if (toggleBtn) {
            toggleBtn.style.display = mode === 'auto' ? 'inline-block' : 'none';
            toggleBtn.textContent = previewDark ? '预览：深色（切换浅色）' : '预览：浅色（切换深色）';
        }

        syncThresholdState();
    }

    document.addEventListener('DOMContentLoaded', function () {
        var form = el('mdcb-settings-form');
        if (!form) return;
        form.addEventListener('input', updatePreview);
        form.addEventListener('change', updatePreview);

        var toggleBtn = el('mdcb-preview-mode-toggle');
        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                previewDark = !previewDark;
                updatePreview();
            });
        }

        // 实时预览栏交互体验
        var pvWrap = el('mdcb-pv-wrap');
        var pvLine = el('mdcb-pv-line');
        var pvCopy = el('mdcb-pv-copy');
        var pvCollapse = el('mdcb-pv-collapse');
        var pvBody = el('mdcb-pv-body');
        var pvCopyTimer = null;

        if (pvWrap) {
            pvWrap.addEventListener('click', function () {
                var cb = el('mdcb_wrap_default');
                if (cb) { cb.checked = !cb.checked; updatePreview(); }
            });
        }
        if (pvLine) {
            pvLine.addEventListener('click', function () {
                var cb = el('mdcb_show_line_numbers');
                if (cb) { cb.checked = !cb.checked; updatePreview(); }
            });
        }
        if (pvCopy) {
            pvCopy.addEventListener('click', function () {
                var mode = el('mdcb_theme_mode').value;
                var schemeKey = el('mdcb_color_scheme').value;
                var scheme = MDCBAdminSchemes[schemeKey] || MDCBAdminSchemes.github;
                var isDark = mode === 'dark' || (mode === 'auto' && previewDark);
                var p = isDark ? scheme.dark : scheme.light;
                pvCopy.textContent = '已复制';
                pvCopy.style.color = p.success;
                if (pvCopyTimer) clearTimeout(pvCopyTimer);
                pvCopyTimer = setTimeout(function () {
                    pvCopy.textContent = '复制';
                    updatePreview();
                }, 1500);
            });
        }
        if (pvCollapse && pvBody) {
            pvCollapse.addEventListener('click', function () {
                var collapsed = pvBody.classList.toggle('is-collapsed');
                pvCollapse.textContent = collapsed ? '+' : '−';
            });
        }

        updatePreview();
    });
})();
JS;
    }

    /**
     * 严格校验并清理设置数据
     */
    public function sanitize_settings($input) {
        if (!is_array($input)) {
            $input = array();
        }

        $defaults  = Markdown_Code_Block::get_defaults();
        $schemes   = Markdown_Code_Block::get_color_schemes();
        $sanitized = array();

        $lang = isset($input['default_language']) ? strtolower(trim(sanitize_text_field($input['default_language']))) : '';
        $sanitized['default_language'] = preg_replace('/[^a-z0-9_+#.-]/', '', $lang);

        $allowed_modes = array('auto', 'light', 'dark');
        $mode = isset($input['theme_mode']) ? (string) $input['theme_mode'] : $defaults['theme_mode'];
        $sanitized['theme_mode'] = in_array($mode, $allowed_modes, true) ? $mode : 'auto';

        $scheme = isset($input['color_scheme']) ? (string) $input['color_scheme'] : $defaults['color_scheme'];
        $sanitized['color_scheme'] = isset($schemes[$scheme]) ? $scheme : 'github';

        $checkboxes = array(
            'wrap_default',
            'show_mac_dots',
            'show_line_numbers',
            'show_copy_button',
            'show_collapse_button',
            'auto_collapse',
            'lazy_load',
            'enhance_core_code',
            'enable_cn_code_tag',
        );
        foreach ($checkboxes as $checkbox) {
            $sanitized[$checkbox] = !empty($input[$checkbox]) ? 1 : 0;
        }

        $font_size = isset($input['font_size']) ? intval($input['font_size']) : intval($defaults['font_size']);
        $sanitized['font_size'] = max(12, min(18, $font_size));

        $max_height = isset($input['max_height']) ? intval($input['max_height']) : intval($defaults['max_height']);
        $sanitized['max_height'] = max(0, min(2000, $max_height));

        $threshold = isset($input['collapse_threshold']) ? intval($input['collapse_threshold']) : intval($defaults['collapse_threshold']);
        $sanitized['collapse_threshold'] = max(5, min(200, $threshold));

        return $sanitized;
    }

    /**
     * 在插件列表中添加快捷设置链接
     */
    public function add_settings_link($links) {
        $url = admin_url('options-general.php?page=' . self::PAGE_SLUG);
        array_unshift($links, '<a href="' . esc_url($url) . '">设置</a>');
        return $links;
    }
}

Markdown_Code_Block::instance();

/**
 * 插件激活钩子：初始化资源目录与默认配置（不覆盖已有用户设置）
 */
register_activation_hook(__FILE__, 'md_code_block_activate');
function md_code_block_activate() {
    $assets_dir = plugin_dir_path(__FILE__) . 'assets';
    foreach (array('css', 'js') as $dir) {
        $path = $assets_dir . '/' . $dir;
        if (!file_exists($path)) {
            wp_mkdir_p($path);
        }
    }

    if (get_option(Markdown_Code_Block::OPTION_NAME, false) === false) {
        add_option(Markdown_Code_Block::OPTION_NAME, Markdown_Code_Block::get_defaults());
    }

    update_option('md_code_block_version', Markdown_Code_Block::VERSION);
}

/**
 * 插件卸载钩子：仅在用户彻底删除插件时清理数据库选项
 */
register_uninstall_hook(__FILE__, 'md_code_block_uninstall');
function md_code_block_uninstall() {
    delete_option(Markdown_Code_Block::OPTION_NAME);
    delete_option('md_code_block_version');
}
