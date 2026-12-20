<?php

namespace App\Services\Domains;

use App\Enums\Availability;

/** Any registrar without an API here: the staff register it themselves and mark it as done. */
class ManualRegistrar implements Registrar
{
    public function __construct(private readonly Rdap $rdap) {}

    public function key(): string
    {
        return 'manual';
    }

    public function name(): string
    {
        return 'By hand';
    }

    public function fields(): array
    {
        return [];
    }

    public function canSell(string $tld): bool
    {
        return true;
    }

    /** The registry knows it. When it does not answer, a domain with nameservers is taken, and one without may still be. */
    public function check(string $label, array $tlds): array
    {
        $known = $this->rdap->check(array_map(fn (string $tld) => "{$label}.{$tld}", $tlds));
        $found = [];
        foreach ($tlds as $tld) {
            $name = "{$label}.{$tld}";
            $found[$tld] = $known[$name] ?? ($this->hasNameservers($name) ? Availability::Taken : Availability::Likely);
        }

        return $found;
    }

    protected function hasNameservers(string $name): bool
    {
        return checkdnsrr($name.'.', 'NS');
    }
}
