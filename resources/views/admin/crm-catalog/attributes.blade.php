@extends('admin.layouts.app')
@section('title', 'Attributi prodotto - Stuart Admin')
@section('page_title', 'Attributi prodotto')
@section('active_nav', 'crm-catalog')
@section('content')
@php $canManage = auth('admin')->user()?->hasAdminPermission('crm_catalog.manage'); @endphp
<div class="catalog-workspace">
    <header class="catalog-page-header"><div><p class="catalog-eyebrow">Catalogo commerciale</p><h1>Attributi prodotto</h1><p>Gestisci le opzioni dei menu delle schede prodotto. Per Modello usa le categorie del catalogo.</p></div><a href="{{ route('admin.crm-catalog.index') }}" class="catalog-button catalog-button-secondary">Torna al catalogo</a></header>
    @if(session('status'))<div class="catalog-surface" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="catalog-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="mt-16 space-y-16">
    @foreach($groups as $kind => $label)
        <section class="catalog-surface" aria-labelledby="attributes-{{ $kind }}">
            <header class="flex flex-wrap items-center justify-between gap-12 border-b border-slate-100 px-20 py-12">
                <h2 id="attributes-{{ $kind }}" class="text-18 font-semibold tracking-tight">{{ $label }}</h2>
                <span class="catalog-badge">{{ $options->get($kind, collect())->count() }} opzioni</span>
            </header>
            <div class="px-12 sm:px-20">
                <div class="hidden md:grid md:grid-cols-[minmax(0,1fr)_96px_100px_176px] gap-12 border-b border-slate-100 py-8 text-12 font-medium text-slate-500" aria-hidden="true">
                    <span>Nome opzione</span><span>Ordine</span><span>Stato</span><span class="text-right">Azioni</span>
                </div>
                <div class="divide-y divide-slate-100">
                @forelse($options->get($kind, collect()) as $option)
                    <div class="py-8">
                        <form id="attribute-edit-{{ $option->id }}" method="POST" action="{{ route('admin.crm-catalog.attributes.update', $option) }}">@csrf @method('PATCH')</form>
                        @if($canManage)
                            <form id="attribute-delete-{{ $option->id }}" method="POST" action="{{ route('admin.crm-catalog.attributes.destroy', $option) }}" onsubmit="return confirm('Eliminare questa opzione?')">@csrf @method('DELETE')</form>
                        @endif
                        <div class="grid grid-cols-2 items-end gap-12 md:grid-cols-[minmax(0,1fr)_96px_100px_176px] md:items-center">
                            <div class="col-span-2 flex min-w-0 items-center gap-12 md:col-span-1">
                                <label class="catalog-field flex-1"><span class="md:sr-only">Nome opzione</span><input form="attribute-edit-{{ $option->id }}" name="name" value="{{ $option->name }}" maxlength="100" required @disabled(!$canManage)></label>
                                <span class="w-[80px] shrink-0 text-11 text-slate-500" title="Prodotti associati">{{ $option->used_count }} {{ $option->used_count === 1 ? 'prodotto associato' : 'prodotti associati' }}</span>
                            </div>
                            <label class="catalog-field"><span class="md:sr-only">Ordine</span><input form="attribute-edit-{{ $option->id }}" name="sort_order" type="number" min="0" max="100000" value="{{ $option->sort_order }}" required @disabled(!$canManage) aria-label="Ordine di {{ $option->name }}"></label>
                            <label class="flex min-h-[42px] cursor-pointer items-center gap-8 text-12 text-slate-600"><input form="attribute-edit-{{ $option->id }}" type="hidden" name="is_active" value="0"><input form="attribute-edit-{{ $option->id }}" type="checkbox" name="is_active" value="1" @checked($option->is_active) @disabled(!$canManage)><span>Attiva</span></label>
                            @if($canManage)
                                <div class="col-span-2 flex items-center justify-end gap-8 md:col-span-1">
                                    <button form="attribute-edit-{{ $option->id }}" class="catalog-button catalog-button-secondary">Salva</button>
                                    <button form="attribute-delete-{{ $option->id }}" class="catalog-button catalog-button-secondary text-red-600 disabled:cursor-not-allowed disabled:opacity-40" @disabled($option->used_count > 0) title="{{ $option->used_count ? 'Opzione in uso: puoi disattivarla' : 'Elimina opzione non utilizzata' }}">Elimina</button>
                                </div>
                            @endif
                        </div>

                    </div>
                @empty
                    <p class="py-24 text-13 text-slate-500">Nessuna opzione. Aggiungi la prima qui sotto.</p>
                @endforelse
                </div>
            </div>
            @if($canManage)
                <form method="POST" action="{{ route('admin.crm-catalog.attributes.store') }}" class="grid items-end gap-12 border-t border-slate-100 bg-slate-50 px-12 py-12 sm:grid-cols-[minmax(0,1fr)_auto] sm:px-20">
                    @csrf<input type="hidden" name="kind" value="{{ $kind }}">
                    <label class="catalog-field"><span>Aggiungi un’opzione · {{ $label }}</span><input name="name" maxlength="100" placeholder="Nome della nuova opzione" required></label>
                    <button class="catalog-button catalog-button-primary">+ Aggiungi opzione</button>
                </form>
            @endif
        </section>
    @endforeach
    </div>
    <p class="mt-20 text-12 leading-relaxed text-slate-500">Le opzioni sono mostrate in ordine crescente. Rinominare un’opzione aggiorna i prodotti associati; disattivarla la esclude dalle nuove selezioni. Puoi eliminare solo le opzioni non utilizzate.</p>
</div>
@endsection
