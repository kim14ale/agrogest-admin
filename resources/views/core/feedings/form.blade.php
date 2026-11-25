@extends('layouts.app')
@section('title', 'Registrar alimentación')
@section('content')
    <x-form-card :action="route('feedings.store')" :back="route('feedings.index')" title="Alimento entregado al lote">
        <div id="feeding" data-lots='@json($lots->mapWithKeys(fn ($l) => [$l->id => $l->feed_id]))' data-lot="{{ old('lot_id') }}" data-feed="{{ old('feed_id') }}">
            <div class="row">
                <div class="col mb-3">
                    <label class="form-label" for="lot_id">Lote</label>
                    <select id="lot_id" name="lot_id" v-model="lotId" class="form-select @error('lot_id') is-invalid @enderror">
                        <option value="">Seleccione un lote…</option>
                        @foreach ($lots as $l)
                            <option value="{{ $l->id }}">{{ $l->code }} · {{ $l->name }}</option>
                        @endforeach
                    </select>
                    @error('lot_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col mb-3">
                    <label class="form-label" for="feed_id">Alimento</label>
                    <select id="feed_id" name="feed_id" v-model="feedId" class="form-select @error('feed_id') is-invalid @enderror">
                        <option value="">Seleccione…</option>
                        @foreach ($feeds as $f)
                            <option value="{{ $f->id }}">{{ $f->name }} (stock {{ number_format($f->stock_kg, 0) }} kg)</option>
                        @endforeach
                    </select>
                    @error('feed_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="hint mt-1">Al elegir el lote se propone el alimento asignado a ese corral.</div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col"><x-field name="fed_at" label="Fecha" type="date" :value="now()->format('Y-m-d')" /></div>
            <div class="col"><x-field name="quantity_kg" label="Cantidad entregada (kg)" type="number" step="0.01" hint="Se descuenta del stock del alimento." /></div>
        </div>
    </x-form-card>
@endsection

@push('scripts')
<script src="{{ asset('js/vue.global.prod.js') }}"></script>
<script>
    const fe = document.getElementById('feeding');
    const lotFeed = JSON.parse(fe.dataset.lots);
    Vue.createApp({
        data: () => ({ lotId: fe.dataset.lot || '', feedId: fe.dataset.feed || '' }),
        watch: { lotId(v) { if (v && lotFeed[v]) this.feedId = String(lotFeed[v]); } },
    }).mount(fe);
</script>
@endpush
