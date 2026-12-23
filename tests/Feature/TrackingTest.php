<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $property = (new \ReflectionClass(Setting::class))->getProperty('memo');
        $property->setAccessible(true);
        $property->setValue(null, null);

        parent::tearDown();
    }

    public function test_admin_can_manage_tracking_and_integrations_with_encrypted_credentials(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('tracking.index'))
            ->assertOk()
            ->assertSee('Tracking &amp; Integrations', false)
            ->assertSee('Meta / Facebook Pixel', false)
            ->assertSee('Google Analytics (GA4)', false)
            ->assertSee('Google Search Console')
            ->assertSee('Custom Tracking Codes')
            ->assertSee('sitemap.xml');

        $this->actingAs($admin)
            ->put(route('tracking.update'), [
                'meta_pixel_id'            => '123456789012345',
                'meta_pixel_code'          => '',
                'meta_capi_enabled'        => '1',
                'meta_capi_token'          => 'super-secret-capi-token',
                'meta_test_event_code'     => 'TEST12345',
                'ga4_measurement_id'       => 'G-TEST12345',
                'ga_measurement_id'        => '',
                'google_tag_code'          => '',
                'google_site_verification' => '<meta name="google-site-verification" content="gsc-verify-xyz">',
                'custom_header_scripts'    => '<meta name="custom-head" content="head-marker">',
                'custom_body_scripts'      => '<script>window.__customBody = "body-marker";</script>',
            ])
            ->assertRedirect(route('tracking.index'))
            ->assertSessionHas('success');

        $this->assertSame('123456789012345', Setting::get('analytics.meta.pixel_id'));
        $this->assertSame('G-TEST12345', Setting::get('analytics.ga4.measurement_id'));
        $this->assertSame('TEST12345', Setting::get('analytics.meta.test_event_code'));

        // The token is encrypted at rest, and readable through Setting::secret().
        $rawStored = (string) DB::table('settings')->where('key', 'analytics.meta.capi_token')->value('value');
        $this->assertNotSame('super-secret-capi-token', $rawStored);
        $this->assertStringNotContainsString('super-secret-capi-token', $rawStored);
        $this->assertSame('super-secret-capi-token', Crypt::decryptString($rawStored));
        $this->assertSame('super-secret-capi-token', Setting::secret('analytics.meta.capi_token'));

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<meta name="google-site-verification" content="gsc-verify-xyz">', $html);
        $this->assertStringContainsString('<meta name="custom-head" content="head-marker">', $html);
        $this->assertStringContainsString('window.__customBody = "body-marker";', $html);
        $this->assertStringNotContainsString('super-secret-capi-token', $html, 'Secret credentials must never be printed to HTML');
        $this->assertStringContainsString('G-TEST12345', $html);
        $this->assertStringContainsString('123456789012345', $html);
    }

    public function test_empty_token_field_keeps_existing_secret_and_remove_checkbox_clears_it(): void
    {
        $admin = $this->admin();

        Setting::setSecret('analytics.meta.capi_token', 'existing-token');
        $this->assertTrue(Setting::hasSecret('analytics.meta.capi_token'));

        $this->actingAs($admin)
            ->put(route('tracking.update'), [
                'meta_pixel_id'      => '123456789012345',
                'ga4_measurement_id' => 'G-TEST12345',
                'meta_capi_token'    => '',
            ])
            ->assertRedirect(route('tracking.index'));

        $this->assertSame('existing-token', Setting::secret('analytics.meta.capi_token'));

        $this->actingAs($admin)
            ->put(route('tracking.update'), [
                'meta_pixel_id'           => '123456789012345',
                'ga4_measurement_id'      => 'G-TEST12345',
                'meta_capi_token'         => '',
                'remove_meta_capi_token'  => '1',
            ])
            ->assertRedirect(route('tracking.index'));

        $this->assertFalse(Setting::hasSecret('analytics.meta.capi_token'));
        $this->assertSame('', Setting::secret('analytics.meta.capi_token'));
    }

    public function test_raw_pixel_and_google_tag_overrides_disable_generated_snippets_and_deduplicate(): void
    {
        $admin  = $this->admin();
        $pixel  = '<script>window.__rawPixel = "pixel-marker";</script>';
        $google = '<script>window.__rawGa = "ga-marker";</script>';

        $this->actingAs($admin)
            ->put(route('tracking.update'), [
                'meta_pixel_id'            => '999888777666555',
                'meta_pixel_code'          => $pixel,
                'ga4_measurement_id'       => 'G-OVERRIDE1',
                'google_tag_code'          => $google,
                'google_site_verification' => 'plain-verification-code',
                'custom_header_scripts'    => $pixel,   // duplicate of pixel code -> output once
                'custom_body_scripts'      => $pixel,   // duplicate of head code -> skipped
            ])
            ->assertRedirect(route('tracking.index'));

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'pixel-marker'), 'Pixel code should only be rendered once');
        $this->assertSame(1, substr_count($html, 'ga-marker'), 'Google tag code should only be rendered once');
        $this->assertStringContainsString('<meta name="google-site-verification" content="plain-verification-code">', $html);

        // Generated snippets must be disabled when raw code is supplied.
        $this->assertStringContainsString('window.ocMetaPixelId = "";', $html);
        $this->assertStringContainsString('window.ocGa4Id = "";', $html);
    }

    public function test_tracking_update_validates_ids_and_rejects_invalid_values(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from(route('tracking.index'))
            ->put(route('tracking.update'), [
                'meta_pixel_id'      => 'not-a-number',
                'ga4_measurement_id' => 'UA-WRONG',
            ])
            ->assertRedirect(route('tracking.index'))
            ->assertSessionHasErrors(['meta_pixel_id', 'ga4_measurement_id']);
    }

    public function test_legacy_plaintext_capi_token_is_still_readable(): void
    {
        Setting::set('analytics.meta.capi_token', 'legacy-plain-token');

        $this->assertSame('legacy-plain-token', Setting::secret('analytics.meta.capi_token'));
    }

    private function admin(): User
    {
        Role::findOrCreate('Super Admin');

        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }
}
