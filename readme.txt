=== Ambiscale LLMs Friendly ===
Contributors: ambiscale
Donate link: https://ambiscale.com
Tags: llms, ai, content-optimization, seo, llms-txt
Requires at least: 6.1
Tested up to: 6.8
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPL-3.0
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Implements the llms.txt specification to make your WordPress content AI-friendly and optimized for Large Language Models (LLMs).

== Description ==

**Ambiscale LLMs Friendly** is a comprehensive WordPress plugin that implements the [llms.txt specification](https://llmstxt.org/) to make your website content more accessible and understandable to Large Language Models (LLMs) like Perplexity, ChatGPT, Claude, and other AI assistants.

As AI tools become increasingly important for content discovery and analysis, websites need a standardized way to provide their information in an LLM-friendly format. This plugin automatically generates structured text files that help AI systems better understand and process your WordPress content.

= What is llms.txt? =

The llms.txt specification (similar to robots.txt) is a proposed standard for helping LLMs understand website content during inference time. It provides a structured markdown file at `/llms.txt` containing key information about your site, making it easier for AI tools to:

* Quickly understand what your site is about
* Access the most important content
* Navigate your site's structure efficiently
* Work within context window limitations

= Key Features =

**📄 Automatic llms.txt Generation**
- Creates `/llms.txt` file following the official specification format
- Includes site name, summary, and detailed description
- Organizes content by post types with customizable headings
- Automatically updates when content changes

**📝 Extended Content Support**
- Generates optional `/llms-full.txt` with complete post content
- Creates individual markdown files for each post
- Supports selective export of specific posts
- Maintains clean, AI-readable markdown format

**🔗 Markdown Page Endpoints**
- Adds `?format=md` parameter to any post/page URL for markdown version
- Implements the llms.txt specification's `.md` URL pattern proposal
- Blocks search engine bots from accessing markdown versions
- Perfect for development environments and API documentation

**⚙️ Flexible Configuration**
- Choose which post types to include (posts, pages, custom post types)
- Customize section headings for each post type
- Set custom excerpts specifically for LLM consumption
- Control excerpt generation for posts without manual excerpts

**📁 Advanced File Management**
- Choose export location: uploads, wp-content, or root directory
- UTF-8 encoding with BOM for maximum compatibility
- Automatic cleanup when changing export directories
- WordPress Filesystem API integration for security

**🔍 SEO Integration**
- Full Yoast SEO sitemap integration
- Adds llms.txt files to XML sitemap
- Proper lastmod timestamps and priorities
- Helps search engines discover your LLM-friendly content

**🛡️ Enterprise Security**
- Comprehensive security headers implementation
- Rate limiting for file generation
- Security event logging with IP tracking
- Capability-based access controls
- Input sanitization and output escaping

**🎨 Modern Admin Interface**
- Clean, intuitive settings page with tabs
- Live preview of generated files
- File status monitoring
- One-click regeneration
- Responsive design

= Use Cases =

* **Developer Documentation**: Make your technical documentation easily accessible to AI coding assistants
* **Business Websites**: Help AI tools understand your products, services, and company information
* **Educational Content**: Enable AI tutors to better comprehend and explain your educational materials
* **News & Blogs**: Allow AI to accurately summarize and reference your articles
* **E-commerce**: Help AI shopping assistants understand your product catalog
* **Personal Portfolios**: Make your work and achievements AI-discoverable


Company site: [Ambiscale](https://ambiscale.com)

== Installation ==

= Automatic Installation =

1. Log in to your WordPress admin dashboard
2. Navigate to Plugins → Add New
3. Search for "Ambiscale LLMs Friendly"
4. Click "Install Now" and then "Activate"
5. Go to Settings → Ambiscale LLMs Friendly to configure

= Manual Installation =

1. Download the plugin ZIP file
2. Log in to your WordPress admin dashboard
3. Navigate to Plugins → Add New → Upload Plugin
4. Choose the downloaded ZIP file
5. Click "Install Now" and then "Activate"
6. Go to Settings → Ambiscale LLMs Friendly to configure

= After Activation =

1. Navigate to Settings → Ambiscale LLMs Friendly
2. Configure your site information (name, summary, details)
3. Select which post types to include
4. Head to Advanced tab to adjust advanced settings
5. Click "Save Changes" on each step
6. Go to Status tab to synchronize the database and generate files
7. All done, your site is LLM friendly

== Frequently Asked Questions ==

= What is the llms.txt specification? =

The llms.txt specification is a proposed standard for providing LLM-friendly content on websites. Similar to robots.txt, it offers a standardized markdown file at `/llms.txt` containing structured information about your site. This helps Large Language Models better understand and process your content during inference time. Learn more at [llmstxt.org](https://llmstxt.org/).

= How does this help my website? =

This plugin makes your content more accessible to AI tools and services by:
- Providing structured, easy-to-parse information
- Reducing the processing needed for AI to understand your site
- Improving accuracy when AI tools reference your content
- Future-proofing your site for AI-powered search and discovery

= What's the difference between llms.txt and llms-full.txt? =

- **llms.txt**: Contains summaries and links to your content, optimized for quick understanding
- **llms-full.txt**: Includes complete post content in markdown format, useful when AI needs full context

= Can I customize what content is included? =

Yes! You can:
- Choose which post types to include
- Set custom headings for each post type
- Write custom excerpts for AI consumption
- Select individual posts for static export
- Control automatic excerpt generation

= How do I access markdown versions of my pages? =

Simply add `?format=md` to any post or page URL. For example:
- Original: `https://yoursite.com/about/`
- Markdown: `https://yoursite.com/about/?format=md`

= Is this compatible with SEO plugins? =

Yes! The plugin includes full integration with Yoast SEO, automatically adding llms.txt files to your XML sitemap. It's also compatible with other major SEO plugins.

= Where are the files stored? =

You can choose from three locations:
- **wp-content/uploads/ambiscale-llms-friendly/** (default)
- **wp-content/ambiscale-llms-friendly/**
- **Root directory** (same level as wp-admin)

= How often are the files updated? =

Files are automatically regenerated when:
- You save or update any post/page
- You change plugin settings
- You manually click "Regenerate export files"

= Is this secure? =

Yes! The plugin includes enterprise-grade security features:
- WordPress Filesystem API usage
- Input sanitization and output escaping
- Rate limiting to prevent abuse
- Security headers implementation
- Access control checks

= Can I use this on a multisite installation? =

Yes, the plugin is compatible with WordPress Multisite. Each site in the network can have its own llms.txt configuration.

== Screenshots ==

1. Main settings page - Configure your site information and content preferences
2. Post type selection - Choose which content types to include with custom headings  
3. Advanced settings - File export options and content generation preferences
4. Status page - Monitor file generation status and directory permissions
5. Preview tab - Live preview of generated llms.txt content
6. Post editor metabox - Set custom LLM excerpts for individual posts
7. Generated llms.txt file example
8. Markdown format endpoint (?format=md) example

== Changelog ==

= 1.0.0 =
* Initial release
* Full implementation of llms.txt specification
* Automatic file generation for llms.txt and llms-full.txt
* Markdown endpoint support (?format=md)
* Yoast SEO integration
* Custom post type support
* Security hardening with rate limiting
* Modern admin interface with live preview
* Individual post markdown export
* Custom LLM excerpts
* Flexible file location options
* Enterprise security features

== Upgrade Notice ==

= 1.0.0 =
Initial release of Ambiscale LLMs Friendly - WordPress implementation of the llms.txt specification.


= Contributing =

We welcome contributions! Visit our [GitHub repository](https://github.com/ambiscale/ambiscale-llms-friendly) to:
- Report bugs
- Suggest features
- Submit pull requests

== Privacy Policy ==

This plugin does not:
- Collect any personal data
- Send data to external servers
- Use cookies
- Track users

All generated files contain only publicly available content from your WordPress site.

== Credits ==

* Developed by [Ambiscale](https://ambiscale.com)
* Based on the [llms.txt specification](https://llmstxt.org/) by Jeremy Howard
* Uses League\HTMLToMarkdown for markdown conversion
* Icons and graphics by Ambiscale design team
