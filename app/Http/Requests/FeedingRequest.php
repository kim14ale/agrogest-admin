<?php

namespace App\Http\Requests;

use App\Models\Feed;
use App\Models\Lot;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Alimentación entregada a un lote. Con estos datos el Core calcula la
 * conversión alimenticia y el costo de alimentación de cada animal.
 */
class FeedingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lot_id' => [
                'required', 'integer', 'exists:lots,id',
                function (string $attr, $value, Closure $fail) {
                    $lot = Lot::find($value);
                    if ($lot && $lot->activeAnimals()->count() === 0) {
                        $fail("El lote {$lot->code} no tiene animales en engorde.");
                    }
                },
            ],
            'feed_id' => ['required', 'integer', 'exists:feeds,id'],
            'fed_at' => ['required', 'date', 'before_or_equal:today'],
            'quantity_kg' => [
                'required', 'numeric', 'gt:0', 'max:20000',
                // No se puede entregar más alimento del que hay en bodega.
                function (string $attr, $value, Closure $fail) {
                    $feed = Feed::find($this->input('feed_id'));
                    if ($feed && is_numeric($value) && $value > $feed->stock_kg) {
                        $fail(sprintf('Stock insuficiente de %s: hay %s kg en bodega.', $feed->name, number_format($feed->stock_kg, 2)));
                    }
                },
            ],
        ];
    }

    public function attributes(): array
    {
        return ['lot_id' => 'lote', 'feed_id' => 'alimento', 'fed_at' => 'fecha', 'quantity_kg' => 'cantidad'];
    }
}
