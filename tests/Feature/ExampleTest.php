<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Laravel has no pages of its own anymore: the root URL hands visitors to the Vue app.
     */
    public function test_the_root_url_redirects_to_the_frontend(): void
    {
        $this->get('/')->assertRedirect(config('app.frontend_url'));
    }
}
