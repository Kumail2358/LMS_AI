<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Tests\SchoolTestCase;

class SidebarTest extends SchoolTestCase
{
    /** The computer sidebar of a page, as [group name => [open, links, marked links]]. */
    private function sidebar(string $url): array
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8">' . $this->get($url)->assertOk()->getContent());
        $xpath = new DOMXPath($dom);

        $groups = [];
        foreach ($xpath->query('//aside[@id="sidebar"]//details') as $group) {
            $labels = fn (string $links) => array_map(
                fn (DOMElement $label) => trim($label->textContent),
                iterator_to_array($xpath->query(".//a{$links}/span[contains(@class, 'sidebar-label')]", $group)),
            );
            $groups[$group->getAttribute('data-nav-group')] = [$group->hasAttribute('open'), $labels(''), $labels('[@aria-current]')];
        }

        return $groups;
    }

    public function test_a_long_menu_opens_only_the_group_of_the_page(): void
    {
        $this->signIn('admin');
        $groups = $this->sidebar(route('admin.fees.day-book'));

        $this->assertSame(['Fees'], array_keys(array_filter($groups, fn ($group) => $group[0])));
        $this->assertSame(['Fee Checkout', 'Class Fee Sheet', 'Day Book', 'Fee Management', 'Fee Types'], $groups['Fees'][1]);
        $this->assertSame(['Day Book'], $groups['Fees'][2]);
    }

    public function test_a_page_without_its_own_link_marks_the_closest_one(): void
    {
        $this->signIn('admin');

        $this->assertSame(['Fee Management'], $this->sidebar(route('admin.fees.defaulters'))['Fees'][2]);
    }

    public function test_short_menus_start_open(): void
    {
        foreach (['teacher', 'student', 'parent'] as $role) {
            $this->signIn($role);
            $groups = $this->sidebar('/dashboard');

            $this->assertNotEmpty($groups);
            $this->assertNotContains(false, array_column($groups, 0), $role);
        }
    }

    public function test_groups_with_nothing_to_show_are_left_out(): void
    {
        $school = $this->user('admin')->institution_id;
        $role = Role::create(['name' => 'Cashier', 'institution_id' => $school, 'permissions' => ['fees.view']]);
        $this->actingAs(User::factory()->create(['institution_id' => $school, 'role_id' => $role->id]));

        $groups = $this->sidebar('/dashboard');

        $this->assertSame(['Fees', 'Communication', 'My Work'], array_keys($groups));
        $this->assertSame(['Class Fee Sheet', 'Day Book', 'Fee Management'], $groups['Fees'][1]);
    }
}
