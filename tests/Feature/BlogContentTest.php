<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BlogContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_blog_preserves_cms_formatting_and_has_valid_blogposting_schema(): void
    {
        $description = '<h2>Buying Guide</h2>'
            . '<div class="callout-box"><p>Helpful tip inside a callout box.</p></div>'
            . '<table><thead><tr><th>Feature</th><th>Detail</th></tr></thead>'
            . '<tbody><tr><td>Material</td><td>Plastic</td></tr></tbody></table>'
            . '<p>Visit <a href="https://example.com/guide">our trusted guide</a> for more.</p>';

        $blog = Blog::query()->create([
            'title'            => 'Complete Blog Formatting Guide',
            'slug'             => 'complete-blog-formatting-guide',
            'meta_title'       => 'SEO Meta Title Should Not Replace Headline',
            'meta_description' => 'Blog meta description for schema and search engines.',
            'canonical_url'    => null,
            'description'      => $description,
            'author'           => 'Jane Doe',
            'cover_photo'      => 'uploads/blogs/cover.jpg',
            'read_time'        => 4,
            'status'           => Blog::STATUS_ACTIVE,
        ]);

        $response = $this->get(route('shop.blog', $blog->slug))->assertOk();
        $html     = (string) $response->getContent();

        // Formatting survives publishing (boxes, tables, links, headings).
        $this->assertStringContainsString('<h2>Buying Guide</h2>', $html);
        $this->assertStringContainsString('class="callout-box"', $html);
        $this->assertStringContainsString('Helpful tip inside a callout box.', $html);
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('<th>Feature</th>', $html);
        $this->assertStringContainsString('<a href="https://example.com/guide">our trusted guide</a>', $html);

        // The responsive/styled blog CSS is shipped and inlined on the page.
        $css = file_get_contents(public_path('frontend/css/shop.css'));
        $this->assertStringContainsString('.blog-content a', $css);
        $this->assertStringContainsString('.blog-content table', $css);
        $this->assertStringContainsString('.blog-content .callout-box', $css);
        $this->assertStringContainsString('.blog-content .callout-info', $css);
        $this->assertStringContainsString('.blog-content .warning-box', $css);
        $this->assertStringContainsString('color: var(--primary)', $css);
        $this->assertStringContainsString('.blog-content table', $html);

        // BlogPosting JSON-LD is generated automatically with all required fields.
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

        $schema = null;
        foreach ($matches[1] as $json) {
            $decoded = json_decode($json, true);
            $this->assertNotNull($decoded, 'All JSON-LD blocks must be valid JSON');
            if (($decoded['@type'] ?? null) === 'BlogPosting') {
                $schema = $decoded;
            }
        }

        $this->assertNotNull($schema, 'BlogPosting schema was not found');
        $this->assertSame($blog->title, $schema['headline']);
        $this->assertSame($blog->title, $schema['name']);
        $this->assertSame('Blog meta description for schema and search engines.', $schema['description']);
        $this->assertSame('Jane Doe', $schema['author']['name'] ?? null);
        $this->assertSame('Person', $schema['author']['@type'] ?? null);
        $this->assertSame('OpenSesame BD', $schema['publisher']['name'] ?? null);
        $this->assertStringContainsString('logo-web.png', $schema['publisher']['logo']['url'] ?? '');
        $this->assertStringContainsString('storage/uploads/blogs/cover.jpg', $schema['image'][0] ?? '');
        $this->assertNotEmpty($schema['datePublished']);
        $this->assertNotEmpty($schema['dateModified']);
        $this->assertSame(url('/'), $schema['publisher']['url'] ?? null);
        $this->assertStringContainsString(route('shop.blog', $blog->slug), $schema['url']);

        // The featured image is also used for Open Graph.
        $this->assertStringContainsString('storage/uploads/blogs/cover.jpg', $html);
    }

    public function test_blog_listing_outputs_complete_blogposting_schema_for_every_post(): void
    {
        $blog = Blog::query()->create([
            'title'            => 'Listing Schema Blog Post',
            'slug'             => 'listing-schema-blog-post',
            'meta_title'       => 'Listing Schema Meta Title',
            'meta_description' => 'Listing schema meta description for search engines.',
            'canonical_url'    => null,
            'description'      => '<p>Listing blog description used as a fallback.</p>',
            'author'           => 'John Writer',
            'cover_photo'      => 'uploads/blogs/listing-cover.jpg',
            'read_time'        => 3,
            'status'           => Blog::STATUS_ACTIVE,
        ]);

        $second = Blog::query()->create([
            'title'            => 'Second Listing Schema Post',
            'slug'             => 'second-listing-schema-post',
            'meta_title'       => 'Second Listing Schema Title',
            'meta_description' => 'Second listing meta description.',
            'canonical_url'    => null,
            'description'      => '<p>Second listing body.</p>',
            'author'           => null,
            'cover_photo'      => null,
            'read_time'        => 2,
            'status'           => Blog::STATUS_ACTIVE,
        ]);

        $updatedAt = now()->addDay()->startOfSecond();
        Blog::query()->whereKey($blog->id)->update(['updated_at' => $updatedAt]);
        $blog->refresh();

        $html = (string) $this->get(route('shop.blogs'))->assertOk()->getContent();

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

        $postings = [];
        $decodedBlocks = [];
        foreach ($matches[1] as $json) {
            $decoded = json_decode($json, true);
            $this->assertIsArray($decoded, 'All JSON-LD blocks on the blog listing must be valid JSON');
            $decodedBlocks[] = $decoded;

            if (($decoded['@type'] ?? null) === 'BlogPosting') {
                $postings[] = $decoded;
            }
        }

        // Each post is a standalone top-level BlogPosting (no ItemList / ListItem
        // wrapper that mixes url + item, which Google flags as invalid).
        $this->assertCount(2, $postings);
        $this->assertEmpty(array_filter($decodedBlocks, static fn ($block) => ($block['@type'] ?? null) === 'ItemList'));
        $this->assertEmpty(array_filter($decodedBlocks, static fn ($block) => ($block['@type'] ?? null) === 'ListItem'));

        $posting = collect($postings)->firstWhere('headline', 'Listing Schema Blog Post');
        $this->assertNotNull($posting, 'BlogPosting schema for the listing item was not found');

        $this->assertSame('Listing Schema Blog Post', $posting['name']);
        $this->assertSame('Listing schema meta description for search engines.', $posting['description']);
        $this->assertSame('John Writer', $posting['author']['name'] ?? null);
        $this->assertSame('Person', $posting['author']['@type'] ?? null);
        $this->assertSame(asset('storage/uploads/blogs/listing-cover.jpg'), $posting['image'][0] ?? null);
        $this->assertSame($blog->created_at->toIso8601String(), $posting['datePublished']);
        $this->assertSame($updatedAt->toIso8601String(), $posting['dateModified']);
        $this->assertSame('OpenSesame BD', $posting['publisher']['name'] ?? null);
        $this->assertSame(url('/'), $posting['publisher']['url'] ?? null);
        $this->assertStringContainsString('logo-web.png', $posting['publisher']['logo']['url'] ?? '');
        $this->assertSame(route('shop.blog', $blog->slug), $posting['url']);
        $this->assertSame(route('shop.blog', $blog->slug), $posting['mainEntityOfPage']['@id'] ?? $posting['mainEntityOfPage']['url'] ?? null);

        $secondPosting = collect($postings)->firstWhere('headline', $second->title);
        $this->assertNotNull($secondPosting);
        $this->assertSame('Organization', $secondPosting['author']['@type'] ?? null);
        $this->assertSame('OpenSesame BD', $secondPosting['author']['name'] ?? null);
        $this->assertStringContainsString('images/og.webp', $secondPosting['image'][0] ?? '');
        $this->assertSame('Second listing meta description.', $secondPosting['description']);
    }

    public function test_blog_cms_editor_has_callout_box_styles_table_and_schema_notice(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('blog.create'))
            ->assertOk()
            ->assertSee('Blog Schema (JSON-LD)')
            ->assertSee('Callout Boxes')
            ->assertSee('callout-box')
            ->assertSee('style_formats')
            ->assertSee('Heading 1=h1')
            ->assertSee("image_description: true", false)
            ->assertSee("a11y_advanced_options: true", false)
            ->assertSee('table')
            ->assertSee(asset('vendor/tinymce/tinymce.min.js'), false)
            ->assertSee("license_key: 'gpl'", false)
            ->assertSee('base_url:', false)
            ->assertDontSee('cdn.tiny.cloud', false);

        $this->actingAs($admin)
            ->get(route('blog.edit', Blog::query()->create([
                'title' => 'Editor Blog', 'slug' => 'editor-blog', 'description' => '<p>Body</p>',
                'status' => Blog::STATUS_ACTIVE,
            ])))
            ->assertOk()
            ->assertSee(asset('vendor/tinymce/tinymce.min.js'), false)
            ->assertDontSee('cdn.tiny.cloud', false);

        // Self-hosted TinyMCE core assets and the plugins/skins used by the
        // editor must be present in the deployed application.
        foreach ([
            'vendor/tinymce/tinymce.min.js',
            'vendor/tinymce/themes/silver/theme.min.js',
            'vendor/tinymce/models/dom/model.min.js',
            'vendor/tinymce/icons/default/icons.min.js',
            'vendor/tinymce/skins/ui/oxide-dark/skin.min.css',
            'vendor/tinymce/skins/ui/oxide-dark/content.min.css',
            'vendor/tinymce/skins/content/dark/content.min.css',
            'vendor/tinymce/plugins/image/plugin.min.js',
            'vendor/tinymce/plugins/table/plugin.min.js',
            'vendor/tinymce/plugins/code/plugin.min.js',
            'vendor/tinymce/plugins/link/plugin.min.js',
        ] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }

    private function admin(): User
    {
        Role::findOrCreate('Super Admin');

        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }
}
