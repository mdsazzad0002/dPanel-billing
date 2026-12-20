<?php

namespace App\Http\Requests\Store;

use App\Enums\Currency;
use App\Services\Billing\Cart;
use App\Services\Billing\CartLine;
use App\Support\Currencies;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** With a domain in the cart it wants what a registrar wants; for hosting only, less. */
class CartOrderRequest extends DomainOrderRequest
{
    /** @var list<CartLine>|null */
    private ?array $lines = null;

    protected function prepareForValidation(): void
    {
        if ($this->domains() !== []) {
            parent::prepareForValidation();
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $common = ['coupon' => ['nullable', 'string', 'max:40']];
        if ($this->domains() === []) {
            return [...Arr::except(OrderRequest::rules(), 'cycle'), ...$common];
        }
        // The owner of a domain is who orders it.
        $common['is_gift'] = ['nullable', Rule::in(['0'])];
        $codes = [];
        foreach ($this->domains() as $line) {
            if ($line->isTransfer()) {
                $codes["auth_codes.{$line->id}"] = ['required', 'string', 'max:255'];
            }
        }

        return [...Arr::except(parent::rules(), ['name', 'action', 'years', 'auth_code']), ...$common, ...$codes];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'is_gift.in' => __('A domain is always for yourself. Order the hosting for someone else on its own.'), 'auth_codes.*.required' => __('Give the transfer code of this domain.')];
    }

    /** @return list<CartLine> in the currency of the order */
    public function lines(): array
    {
        $currency = $this->input('currency');

        return $this->lines ??= app(Cart::class)->lines(is_string($currency) && in_array($currency, Currencies::activeCodes(), true) ? Currency::from($currency) : Currencies::main());
    }

    /** @return array<string, string> by ID of the line */
    public function authCodes(): array
    {
        return array_map(strval(...), (array) $this->validated('auth_codes', []));
    }

    /** @return list<string> */
    protected function newDomains(): array
    {
        return array_values(array_map(fn (CartLine $line) => $line->title(), array_filter($this->domains(), fn (CartLine $line) => ! $line->isTransfer())));
    }

    /** @return list<CartLine> */
    private function domains(): array
    {
        return array_values(array_filter($this->lines(), fn (CartLine $line) => $line->domain !== null));
    }
}
