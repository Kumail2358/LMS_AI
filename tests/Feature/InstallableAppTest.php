<?php

namespace Tests\Feature;

use Tests\SchoolTestCase;

class InstallableAppTest extends SchoolTestCase
{
    public function test_the_manifest_has_what_browsers_ask_for(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['OmniEdu', 'standalone', 'dashboard'], [$manifest['name'], $manifest['display'], $manifest['start_url']]);
        foreach ($manifest['icons'] as $icon) {
            [$width, $height] = getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
        }
        $plain = array_column(array_filter($manifest['icons'], fn (array $icon) => !isset($icon['purpose'])), 'sizes');
        $this->assertSame(['192x192', '512x512'], array_values($plain));
    }

    public function test_the_app_starts_and_can_be_installed_from_every_page(): void
    {
        $this->get('/install')->assertOk()->assertSee('iPhone or iPad')->assertSee('Go to sign in');
        $this->get('/login')->assertSee(asset('manifest.json'), false)->assertSee(route('install'));

        foreach (['admin', 'teacher', 'student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get('/dashboard')->assertOk()->assertSee(asset('manifest.json'), false)->assertSee(route('install'));
            $this->get('/install')->assertOk()->assertSee('Back to the dashboard');
        }
    }

    public function test_the_page_without_internet_needs_nothing_else(): void
    {
        $page = file_get_contents(public_path('offline.html'));
        $this->assertDoesNotMatchRegularExpression('/(src|href)=|url\(/', $page);
        $this->assertStringContainsString("'offline.html'", file_get_contents(public_path('sw.js')));
    }
}
