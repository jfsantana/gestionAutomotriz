<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Tests\TestCase;

class PaginationRenderingTest extends TestCase
{
    public function test_default_numbered_pagination_uses_bootstrap_and_preserves_filter_links(): void
    {
        $paginator = new LengthAwarePaginator(range(11, 20), 30, 10, 2, ['path' => '/vehicles']);

        $html = $paginator->appends(['search' => 'ABC'])->links()->toHtml();

        $this->assertStringContainsString('class="pagination"', $html);
        $this->assertStringContainsString('class="page-link"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('href="/vehicles?search=ABC&amp;page=1" rel="prev"', $html);
        $this->assertStringContainsString('href="/vehicles?search=ABC&amp;page=3" rel="next"', $html);
        $this->assertStringNotContainsString('<svg', $html);
    }

    public function test_default_simple_pagination_uses_bootstrap_and_disables_previous_on_first_page(): void
    {
        $paginator = new Paginator(range(1, 11), 10, 1, ['path' => '/customers']);

        $html = $paginator->links()->toHtml();

        $this->assertStringContainsString('class="pagination"', $html);
        $this->assertStringContainsString('class="page-item disabled" aria-disabled="true"', $html);
        $this->assertStringContainsString('href="/customers?page=2" rel="next"', $html);
        $this->assertStringNotContainsString('rel="prev"', $html);
        $this->assertStringNotContainsString('<svg', $html);
    }
}
