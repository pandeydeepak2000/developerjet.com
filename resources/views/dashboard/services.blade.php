@extends('layouts.dashboard')

@section('title', 'Services')
@section('heading', 'Services')
@section('subheading', 'Your hosted services, their setup stage and their renewals.')

@section('dash-actions')
    <a class="button-primary dash-btn" href="{{ route('plans') }}"><x-icon name="spark" :size="18" /> New service</a>
@endsection

@section('dash')
    @if ($counts['all'] === 0)
        <x-empty-state icon="server" title="No services yet" text="Services appear here after an order is paid and the VPS has been set up by our team." action="Browse plans" :action-url="route('plans')" />
    @else
        <div class="svc-list-tools">
            <nav class="svc-filter" aria-label="Filter services by status">
                @foreach (['all' => ['All']] + $filters as $key => [$label])
                    <a href="{{ route('dashboard.services', array_filter(['status' => $key === 'all' ? null : $key, 'q' => $q ?: null])) }}"
                       class="svc-filter__chip {{ $status === $key ? 'is-active' : '' }}" @if ($status === $key) aria-current="page" @endif>
                        {{ $label }} <span class="svc-filter__count">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </nav>
            <form method="GET" action="{{ route('dashboard.services') }}" class="svc-search" role="search">
                @if ($status !== 'all')<input type="hidden" name="status" value="{{ $status }}">@endif
                <label class="sr-only" for="svc-q">Search services</label>
                <input id="svc-q" type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Search name, product, address, IP or #id" autocomplete="off">
                <button class="button-secondary" type="submit">Search</button>
                @if ($q !== '')<a class="svc-search__clear" href="{{ route('dashboard.services', array_filter(['status' => $status === 'all' ? null : $status])) }}">Clear</a>@endif
            </form>
        </div>

        @if ($services->isEmpty())
            <div class="panel svc-list-empty">
                <p><strong>No services match{{ $q !== '' ? ' “'.$q.'”' : '' }}{{ $status !== 'all' ? ' in '.$filters[$status][0] : '' }}.</strong></p>
                <p class="muted"><a href="{{ route('dashboard.services') }}">Show all services</a></p>
            </div>
        @else
            <p class="muted small svc-list-summary">Showing {{ $services->firstItem() }}–{{ $services->lastItem() }} of {{ $services->total() }} {{ \Illuminate\Support\Str::plural('service', $services->total()) }}</p>
            <div class="svc-rows" role="list">
                <div class="svc-row svc-row--head" aria-hidden="true">
                    <span>Service</span><span>Status</span><span>Address / IP</span><span>Next renewal</span><span></span>
                </div>
                @foreach ($services as $service)
                    @php
                        $sub = $service->subscription;
                        $open = $sub?->invoices->first(fn ($i) => $i->isUnpaid());
                        $ended = $sub && in_array($sub->status, ['cancelled', 'expired'], true);
                        $profile = $service->plan?->resourceProfile;
                        $where = $service->status === 'active' ? ($service->appDomain() ?? $service->server?->ip_address) : null;
                        $product = $registry->recipe($service->kind)['label'] ?? \Illuminate\Support\Str::headline($service->kind);
                    @endphp
                    <article class="svc-row" role="listitem">
                        <div class="svc-row__main">
                            <span class="dash-service__icon"><x-icon name="server" :size="18" /></span>
                            <div class="svc-row__title">
                                <a href="{{ route('dashboard.services.show', $service) }}">{{ $service->label }}</a>
                                <small>{{ $product }} · {{ $service->plan?->name ?? 'Plan to be confirmed' }}@if ($profile?->vcpu) · {{ $profile->vcpu }} vCPU · {{ $profile->ram_gb }} GB @endif · #{{ $service->id }}</small>
                            </div>
                        </div>
                        <div class="svc-row__status" data-label="Status">
                            <x-status-badge :status="$service->status" />
                            @if ($service->status !== 'active')<small>{{ \App\Support\DeploymentProgress::stageLabel($service) }}</small>@endif
                        </div>
                        <div class="svc-row__where" data-label="Address / IP"><span>{{ $where ?? '—' }}</span></div>
                        <div class="svc-row__renew" data-label="Next renewal">
                            {{ $ended ? '—' : ($service->renews_at?->format('d M Y') ?? '—') }}
                            @if ($sub?->cycleLabel())<small>{{ $sub->cycleLabel() }}</small>@endif
                        </div>
                        <div class="svc-row__actions">
                            @if ($open && $open->order_id)<a class="dash-chip-link is-warn" href="{{ route('dashboard.orders.show', $open->order_id) }}">Pay {{ $open->number }}</a>@endif
                            <a class="dash-chip-link" href="{{ route('dashboard.services.show', $service) }}">Manage <x-icon name="arrow-right" :size="16" /></a>
                        </div>
                    </article>
                @endforeach
            </div>
            {{ $services->links() }}
        @endif
    @endif
@endsection
