<?php

namespace App\Http\Controllers;

use App\Services\SeoMetadataResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class FrontendController extends Controller
{
    public function __invoke(Request $request, SeoMetadataResolver $seo): Response
    {
        $entry = public_path('ui/index.html');

        abort_unless(is_file($entry), 503, 'Build the React UI with npm run build:laravel.');

        $html = file_get_contents($entry);
        abort_if($html === false, 503, 'Could not read the compiled UI entrypoint.');

        $meta = $seo->resolve($request);
        $rendered = $seo->injectIntoHtml($html, $meta);

        return response($rendered, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            'X-Robots-Tag' => $meta['robots'],
        ]);
    }
}
