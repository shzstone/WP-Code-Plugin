# WP Code Plugin

[![Version](https://img.shields.io/badge/version-2.4.2-blue.svg)](https://blog.cacca.cc/)
[![WordPress](https://img.shields.io/badge/WordPress-5.8%2B-21759b.svg)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-GPLv2%2B-green.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

一款专为 WordPress 设计的高性能、现代美观的 Markdown 风格代码高亮插件。全面接管原生 Gutenberg 代码块、经典编辑器短代码与自定义标签，针对**超长代码渲染性能**与**跨端（PC / 移动端）折行行号对齐**进行了底层架构级优化。

---

## 核心特性

### 极速性能与零卡顿渲染
- **真正按需加载（零 FOUC）**：仅在当前文章或主循环文章列表检测到代码块时才在 `<head>` 加载资源，无代码页面 **0 字节额外开销**；WordPress 6.3+ 自动启用 `defer` 非阻塞脚本加载，静态资源版本号自动拼接 `filemtime()`。
- **超长代码服务端预分块 + `content-visibility: auto`**：超过 `150` 行或 `12KB` 的长代码由服务端按空行/块边界自动切分为约 `100` 行一段，配合浏览器原生视口虚拟化跳过屏外排版与重排，首屏秒开。
- **帧预算懒水合调度**：通过 `IntersectionObserver` 按视口与每帧 `8ms` 时间预算渐进完成 Prism 语法分词与行号渲染，万行代码不卡顿主线程；主动开启 `Prism.manual = true` 防止整页同步阻塞。
- **精简按需内联样式**：外部样式存在时仅内联约 `1.5KB` CSS 变量配置；无外部 `assets/` 时亦可单文件独立兜底运行。

### 视觉打磨与绝对行号对齐
- **CSS Grid 逐行对齐引擎**：行号单元格与代码单元格同处同一 CSS Grid 行（`.mdcb-row`），无论是移动端窄屏自动折行、中英文混排、字体切换还是缩放窗口，行号与代码均保持 **0px 严格对齐**。
- **4 套双模式高对比度配色预设**：
  - `GitHub 现代`（默认）
  - `One Light / One Dark Pro`
  - `Tokyo Night`（柔和护眼）
  - `Catppuccin Latte / Mocha`
- **自适应暗黑模式**：`auto` 模式同时响应系统 `prefers-color-scheme: dark` 以及常见 WordPress 主题暗黑类（`html.dark`、`[data-theme="dark"]`、`body.dark-mode`、`body.night-mode` 等），并支持强制浅色/深色。
- **现代交互工具栏**：macOS 风格三色窗口圆点（纯 CSS，可开关）、自动换行切换、行号显示切换、一键复制（兼容 HTTPS Clipboard API 与 HTTP/iOS 回退，自动排除行号与不间断空格）、折叠/展开与超长代码自动折叠。

### 编辑器生态与内容保护
- **内容防污染保护管道**：在 `the_content` 优先级 `9` 抢先隔离保护代码块，在 `12` 还原，并注册 `no_texturize_shortcodes` / `no_texturize_tags`，彻底避免 WordPress `wpautop` 注入 `<p>`/`<br>` 与 `wptexturize` 篡改直引号/连字符；自动剥离编辑器粘贴误带的富文本标签（如 `<em>`），同时 100% 保留用户手写的真实 HTML 代码。
- **多编辑器支持**：
  - **Gutenberg 区块编辑器**：自动接管增强原生「代码（`core/code`）」块，同时提供专属「Markdown 代码块（`markdown-code/code`）」支持侧边栏设置与剪贴板一键粘贴。
  - **经典编辑器**：内置 Quicktags 文本快捷按钮与 TinyMCE 可视化弹窗（快捷键 `Ctrl + Shift + C`）。
- **无障碍、RSS 与打印友好**：完整支持 `role="region"`、`aria-pressed`、`aria-expanded`、`prefers-reduced-motion`；RSS/Atom 订阅自动输出纯净语义化 `<pre><code>`；打印自动隐藏工具栏并白底换行输出。

---

## 目录结构

```text
WP-Code/
├── WP-Code.php                     # 插件主入口、短代码/区块解析、主题变量、后台设置与实时预览
├── README.md
└── assets/
    ├── css/
    │   ├── md-code-block.css       # 前端代码块主题变量、CSS Grid 行对齐、响应式与打印样式
    │   ├── prism.css               # Prism 基础样式
    │   ├── gutenberg-block.css     # Gutenberg 区块编辑器样式
    │   └── admin-editor.css        # 经典编辑器与 Quicktags 样式
    └── js/
        ├── md-code-block.js        # 分块虚拟化、视口懒高亮、自动语言检测、复制/折叠/换行引擎
        ├── prism.js                # Prism.js 核心与内置多语言语法包
        ├── gutenberg-block.js      # Gutenberg 自定义代码块（原生 wp.element 实现，免编译）
        └── tinymce-plugin.js       # 经典编辑器 TinyMCE 插件
```

---

## 安装与部署

1. 将本仓库目录重命名为 `wp-code`（或直接打包为 `.zip`）。
2. 上传到 WordPress 站点的 `wp-content/plugins/` 目录，或在 WordPress 后台 **插件 → 安装插件 → 上传插件** 安装并启用。
3. 进入 WordPress 后台 **设置 → 代码块设置** 即可自定义配色、字号、行号与交互选项，右侧支持实时所见即所得预览。

> **升级提示**：覆盖更新文件后，请清理站点缓存插件（含移动端缓存、CSS/JS 合并压缩缓存）与 CDN 缓存，并使用无痕窗口或 `Ctrl + F5` 强刷验证。若缓存插件开启了「移除静态资源查询字符串（Remove Query Strings）」，建议关闭以确保版本更新后浏览器能及时拉取最新脚本与样式。

---

## 使用指南

### 1. 短代码 `[code]`

支持全局默认配置，也可通过属性进行单块级覆盖：

```text
[code lang="php" title="app.php" line="1" wrap="1" collapse="0"]
<?php
echo 'Hello, WordPress!';
[/code]
```

| 属性 | 说明 | 示例值 |
| :--- | :--- | :--- |
| `lang` | 编程语言标识（支持别名，留空则使用默认语言或自动识别） | `php`、`js`、`py`、`bash` |
| `title` | 自定义顶部栏标题（留空则显示格式化后的语言名） | `docker-compose.yml` |
| `line` | 单块覆盖是否显示行号（`1`/`true` 开启，`0`/`false` 关闭） | `1` / `0` |
| `wrap` | 单块覆盖是否开启自动换行 | `1` / `0` |
| `collapse` | 单块覆盖是否强制初始折叠 | `1` / `0` |
| `highlight` | 透传 `data-line` 属性用于行高亮标记 | `2,5-7` |

### 2. 中文标签 `<代码>`

支持与 `[code]` 相同的属性：

```html
<代码 lang="bash" title="deploy.sh">
#!/usr/bin/env bash
./ldapmgr.sh info --show-pass
</代码>
```

### 3. Gutenberg 区块编辑器

- **原生「代码」块（`core/code`）**：直接插入即可自动接管美化；在区块右侧边栏「高级 → 附加 CSS 类」中填写 `language-python`、`language-bash` 等即可指定语言，留空则由前端自动检测。
- **「Markdown 代码块」（`markdown-code/code`）**：提供编程语言下拉选择、自定义标题、行号开关、复制按钮开关与剪贴板一键粘贴。

### 4. 经典编辑器

- **可视化模式（TinyMCE）**：点击工具栏「代码块」按钮或使用快捷键 `Ctrl + Shift + C` 弹窗插入，选中已有短代码右键可二次编辑。
- **文本模式（Quicktags）**：工具栏内置 `代码`、`PHP`、`JavaScript`、`Python`、`CSS`、`HTML`、`Shell` 快捷标签。

---

## 内置语言支持

内置 `prism.js` 与前端自动语言检测，支持以下语言及常见别名自动归一化：

- **Web / 脚本**：`HTML` / `XML` / `SVG`、`CSS`、`JavaScript`（`js`、`mjs`、`cjs`）、`TypeScript`（`ts`）、`PHP`、`Python`（`py`、`py3`）、`Ruby`（`rb`）
- **系统 / 运维**：`Bash` / `Shell`（`sh`、`shell`、`zsh`）、`SQL`、`YAML`（`yml`）、`JSON`、`Dockerfile`（`docker`）、`Nginx`（`conf`）
- **编译型语言**：`C`、`C++`（`cpp`、`cxx`、`cc`）、`Java`、`Go`、`Rust`（`rs`）
- **纯文本**：`plaintext`（`txt`、`text`、`plain`）

> 若某语言仅在标签映射中而未打包进当前 `assets/js/prism.js`（如 `scss`、`powershell`、`kotlin`、`swift` 等），代码仍会以规范排版和行号正常渲染，或可自行重新构建包含对应语言的 `prism.js` 覆盖替换。

---

## 后台设置说明

进入 **设置 → 代码块设置**（保存于数据库 `md_code_block_settings`，彻底卸载插件时自动清理）：

| 分组 | 设置项 | 说明 |
| :--- | :--- | :--- |
| **外观与主题** | 主题模式 / 配色方案 | 支持自动（跟随系统与主题暗黑类）/ 浅色 / 深色，及 4 套双模式配色 |
| | 窗口装饰圆点 / 字号 / 最大高度 | 控制 macOS 三色圆点、`12–18px` 字号、最大滚动高度（`0` 为不限） |
| **显示与交互** | 默认编程语言 | 未指定语言时的全局回退语言 |
| | 自动换行 / 行号 / 复制 / 折叠 | 控制各工具栏开关默认状态与自动折叠行数阈值（`5–200` 行） |
| **性能与兼容** | 按需加载前端资源 | 建议开启；若主题启用 PJAX 局部无刷新跳转且首页无代码，可按需关闭 |
| | 接管 Gutenberg / 中文标签解析 | 按需开关 `core/code` 接管与 `<代码>` 标签解析 |

---

## 开发者接口

### PHP Filter Hooks

```php
// 1. 修改默认配置
add_filter('md_code_block_defaults', function ($defaults) {
    $defaults['color_scheme'] = 'tokyo';
    return $defaults;
});

// 2. 控制特定页面是否加载前端资源（适用于小工具或自定义字段渲染场景）
add_filter('md_code_block_should_enqueue', function ($has_code) {
    return $has_code || is_page('docs');
});

// 3. 扩展语言别名映射
add_filter('md_code_block_language_aliases', function ($aliases) {
    $aliases['golang'] = 'go';
    return $aliases;
});

// 4. 二次定制最终输出 HTML
add_filter('md_code_block_markup', function ($html, $code_plain, $lang, $title, $args) {
    return $html;
}, 10, 5);
```

### 前端全局方法

如果你的主题使用 AJAX / PJAX 局部加载文章内容，可在容器更新后手动触发初始化：

```js
if (typeof window.MDCodeBlockInit === 'function') {
    window.MDCodeBlockInit(document.getElementById('pjax-container'));
}
```
*(插件已默认监听 `pjax:complete` 与 `pjax:end` 事件。)*

---

## 环境要求与许可

- **WordPress**：5.8 及以上
- **PHP**：7.4 及以上
- **许可协议**：[GPL v2 or later](https://www.gnu.org/licenses/gpl-2.0.html)
