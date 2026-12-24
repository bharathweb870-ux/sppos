<?php

namespace App\Services;

class ModuleRegistry
{
    public function all(): array
    {
        return config('modules.modules', []);
    }

    public function get(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    public function keys(): array
    {
        return array_keys($this->all());
    }
}
