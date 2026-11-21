@props(['label' => 'Sign in with SSO'])

@if (\Tohawk89\SsoClient\Sso::active())
    <a href="{{ route('sso.login') }}" {{ $attributes->merge(['class' => 'btn btn-primary w-full']) }}>
        {{ $label }}
    </a>
@endif

@if (session('sso_error'))
    <div role="alert" class="alert alert-error mt-3 text-sm">{{ session('sso_error') }}</div>
@endif
