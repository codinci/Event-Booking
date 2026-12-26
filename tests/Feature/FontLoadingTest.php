<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FontLoadingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Browsers use the last matching @font-face rule. When each format has its
     * own rule, they preload WOFF2 and then download WOFF for the same text.
     */
    public function test_each_font_weight_has_one_rule_that_prefers_the_preloaded_file(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        preg_match_all('/@font-face\s*{([^}]+)}/', $html, $rules);
        preg_match_all('/<link\b[^>]*as="font"[^>]*>/', $html, $preloads);
        $this->assertCount(3, $rules[1]);
        $this->assertCount(3, $preloads[0]);

        $weights = [];

        foreach ($rules[1] as $rule) {
            $this->assertMatchesRegularExpression('/font-weight: (\d+)/', $rule);
            preg_match('/font-weight: (\d+)/', $rule, $weight);
            $weights[] = $weight[1];

            // The first source a browser supports wins.
            preg_match('/src:\s*url\("([^"]+)"\) format\("([^"]+)"\)/', $rule, $source);
            $this->assertSame('woff2', $source[2]);
            $this->assertStringContainsString($source[1], implode($preloads[0]));
        }

        $this->assertSame(['400', '500', '600'], $weights);
    }
}
