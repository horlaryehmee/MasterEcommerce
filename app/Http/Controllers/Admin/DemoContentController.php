<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\DemoContent;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin → Templates → Demo content: load a demo store, or remove it before adding real products. */
class DemoContentController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['niche' => ['required', Rule::in(array_keys(DemoSeeder::available()))]]);
        $this->ensureDemoOnly();

        // The loaded demo is cleared first, so demos never mix (choosing the same one again resets it).
        DemoContent::replace($data['niche']);

        return redirect()->route('admin.templates.index')->with('success', DemoSeeder::NICHES[$data['niche']][1].' demo is loaded. Open your website to see it.');
    }

    public function destroy(): RedirectResponse
    {
        $this->ensureDemoOnly();
        DemoContent::remove();

        return redirect()->route('admin.templates.index')->with('success', 'Demo content removed. Your website is ready for your own products.');
    }

    protected function ensureDemoOnly(): void
    {
        if ($reason = DemoContent::blockedReason()) {
            throw ValidationException::withMessages(['demo' => 'Demo content can only be changed on a website without its own products: '.$reason]);
        }
    }
}
