@if (! filament()->auth()->check())
    <div class="hrppn-auth-locale-bar">
        @include('filament.components.locale-switcher')
    </div>
@endif
