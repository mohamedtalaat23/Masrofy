<?php
namespace App\Html;

use Illuminate\Support\ServiceProvider;

final class HtmlViews extends ServiceProvider
{
    public function boot(): void
    {
        view()->addExtension('html', 'masrofy', fn () => new HtmlEngine());
    }
}
