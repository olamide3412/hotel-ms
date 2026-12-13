<?php

use App\Models\Log;
use Illuminate\Support\Facades\Auth;

if (! function_exists('log_new')) {
    function log_new(string $log_msg, ?array $changes = null): void
    {
        Log::create([
            'log' => $log_msg,
            'changes' => ! empty($changes) ? array_values($changes) : null,
            'user_id' => Auth::check() ? Auth::user()->id : null,
        ]);
    }
}

if (! function_exists('build_change_diff')) {
    /**
     * Build a list of changed fields: [['field' => 'Base Rate', 'old' => '₦35,000.00', 'new' => '₦45,000.00'], ...]
     */
    function build_change_diff(array $before, array $after): array
    {
        $changes = [];
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));

        foreach ($keys as $field) {
            $oldVal = $before[$field] ?? null;
            $newVal = $after[$field] ?? null;

            $normOld = is_bool($oldVal) ? ($oldVal ? 'Yes' : 'No') : (is_array($oldVal) ? implode(', ', $oldVal) : (string) ($oldVal ?? '—'));
            $normNew = is_bool($newVal) ? ($newVal ? 'Yes' : 'No') : (is_array($newVal) ? implode(', ', $newVal) : (string) ($newVal ?? '—'));

            if (trim($normOld) === '') {
                $normOld = '—';
            }
            if (trim($normNew) === '') {
                $normNew = '—';
            }

            if ($normOld !== $normNew) {
                $changes[] = [
                    'field' => $field,
                    'old' => $normOld,
                    'new' => $normNew,
                ];
            }
        }

        return $changes;
    }
}
