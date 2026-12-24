<?php

namespace Tests;

use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

/** Runs against the seeded demo school. */
abstract class SchoolTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function user(string $role): User
    {
        return User::where('email', "{$role}@omniedu.edu")->firstOrFail();
    }

    protected function signIn(string $role): User
    {
        $this->actingAs($user = $this->user($role));

        return $user;
    }

    /**
     * Open a page, find the form that posts to $action, and submit it the way a browser would:
     * its hidden fields and default values, plus $input. Fails if $input names a field the
     * form does not have, so a page and its controller cannot drift apart.
     */
    protected function submitForm(string $page, string $action, array $input = []): TestResponse
    {
        $html = $this->get($page)->assertOk()->getContent();

        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8">' . $html);
        $xpath = new DOMXPath($dom);

        $form = null;
        foreach ($xpath->query('//form') as $candidate) {
            if (strtoupper($candidate->getAttribute('method')) === 'POST' && $candidate->getAttribute('action') === $action) {
                $form = $candidate;
                break;
            }
        }
        $this->assertNotNull($form, "No form on {$page} posts to {$action}.");

        [$names, $defaults] = $this->readFields($xpath, $form);

        foreach (array_keys($input) as $name) {
            $this->assertContains($name, $names, "The form on {$page} has no field named {$name}.");
        }

        // "a[1]=x" style names become nested arrays, as PHP does with a real request.
        $files = array_filter($input, 'is_object');
        parse_str(http_build_query(array_merge($defaults, array_diff_key($input, $files))), $data);
        foreach ($files as $name => $file) {
            data_set($data, str_replace(['[', ']'], ['.', ''], $name), $file);
        }

        return $this->from($page)->post($action, $data);
    }

    private function readFields(DOMXPath $xpath, DOMElement $form): array
    {
        $names = $defaults = [];

        foreach ($xpath->query('.//input[@name] | .//select[@name] | .//textarea[@name] | .//button[@name]', $form) as $field) {
            $name    = $field->getAttribute('name');
            $type    = $field->getAttribute('type');
            $isList  = str_ends_with($name, '[]');
            $names[] = $name = $isList ? substr($name, 0, -2) : $name;

            if ($field->nodeName === 'select') {
                $option = $xpath->query('.//option[@selected]', $field)->item(0) ?? $xpath->query('.//option', $field)->item(0);
                $defaults[$name] = $option?->getAttribute('value') ?? '';
            } elseif ($field->nodeName === 'textarea') {
                $defaults[$name] = $field->textContent;
            } elseif (in_array($type, ['checkbox', 'radio'], true)) {
                if ($field->hasAttribute('checked') && $isList) {
                    $defaults[$name][] = $field->getAttribute('value');
                } elseif ($field->hasAttribute('checked')) {
                    $defaults[$name] = $field->getAttribute('value');
                }
            } elseif (!in_array($type, ['file', 'submit'], true) && $field->nodeName !== 'button') {
                $defaults[$name] = $field->getAttribute('value');
            }
        }

        return [$names, $defaults];
    }
}
