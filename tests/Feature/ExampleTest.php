<?php

declare(strict_types=1);

test('root url redirects to admin panel', function (): void {
    $this->get('/')->assertRedirect('/admin');
});
