@extends('install.layout', ['title' => 'Your site', 'step' => 3])

@section('content')
    <h1 class="text-2xl font-bold tracking-tight">Your {{ $kind }} and login</h1>
    <p class="mt-2 text-sm text-zinc-600">The database works. Last step: name your {{ $kind }} and create your administrator login.</p>

    @error('install')
        <p class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>
    @enderror

    <script defer src="{{ asset('js/install-site.js') }}"></script>
    <form method="POST" action="{{ \App\Support\Installer::detectUrl() }}/install/finish" class="mt-6 space-y-4" id="install-site">
        @csrf
        @include('install.field', ['name' => 'site_name', 'label' => $kind === 'store' ? 'Business name' : 'Name', 'value' => old('site_name', $siteName ?? '')])
        @include('install.field', ['name' => 'url', 'label' => 'Website address', 'value' => old('url', $url), 'help' => 'Detected automatically. Use https:// if your site has SSL.'])
        <div class="border-t border-zinc-100 pt-4"></div>
        @include('install.field', ['name' => 'name', 'label' => 'Your name', 'value' => old('name')])
        @include('install.field', ['name' => 'email', 'label' => 'Admin email', 'type' => 'email', 'value' => old('email')])
        @include('install.field', ['name' => 'password', 'label' => 'Admin password', 'type' => 'password', 'help' => $minPassword ?? 'At least 8 characters with letters and numbers.'])
        @include('install.field', ['name' => 'password_confirmation', 'label' => 'Repeat password', 'type' => 'password'])
        @if ($kind === 'store')
            <label class="block rounded-xl bg-zinc-50 p-3 text-sm">
                <span class="block font-medium">Demo products</span>
                <span class="mb-2 block text-xs text-zinc-500">Sample categories, products and pictures to see how it looks, with a matching template. You can delete them later.</span>
                <select name="demo" class="h-11 w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm">
                    <option value="">No demo: start empty</option>
                    @foreach ($demos as $key => $label)
                        <option value="{{ $key }}" @selected(old('demo') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <button class="flex h-12 w-full items-center justify-center rounded-xl bg-zinc-900 text-sm font-semibold text-white hover:bg-zinc-700 disabled:opacity-60">Install</button>
    </form>
@endsection
