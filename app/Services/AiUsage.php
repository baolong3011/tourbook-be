<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Chatbot limits and statistics. Questions and answers are never stored. */
class AiUsage
{
    /**
     * Take one turn before Gemini is called.
     *
     * @return array{allowed: bool, audience: string, reason: ?string, limit: int, remaining: int, id: ?int}
     */
    public static function reserve(?User $user, string $visitor, string $address): array
    {
        [$audience, $subject] = self::who($user, $visitor);
        $limits = config('ai.limits');
        // The person first, so their own limit is the reason they are given.
        $rules = [$subject => [$audience, $limits[$audience]]];
        if (!$user) {
            $rules[self::hash('address:'.$address)] = ['address', $limits['address']];
        }
        $rules['site'] = ['site', $limits['site']];
        do {
            $result = self::take($rules, $audience, $subject);
            // Null means that midnight passed while waiting for the lock. Count the turn in the new day.
        } while ($result === null);

        if (random_int(1, 200) === 1) {
            DB::table('ai_usage_limits')->where('day', '<', now()->subDays(2)->toDateString())->delete();
        }

        return $result + ['audience' => $audience];
    }

    private static function take(array $rules, string $audience, string $subject): ?array
    {
        $now = now();
        $day = $now->toDateString();
        // Outside the transaction, so two first requests do not wait on each other's insert.
        DB::table('ai_usage_limits')->insertOrIgnore(array_map(
            fn ($key) => ['day' => $day, 'subject' => $key], array_map('strval', array_keys($rules))));

        return DB::transaction(function () use ($rules, $now, $day, $audience, $subject) {
            // Always lock in the same order.
            $rows = DB::table('ai_usage_limits')->where('day', $day)->whereIn('subject', array_map('strval', array_keys($rules)))
                ->orderBy('subject')->lockForUpdate()->get()->keyBy('subject');
            if (now()->toDateString() !== $day) {
                return null;
            }
            // Read after waiting for the lock, and never go back to an earlier minute than the last turn.
            $minute = max(intdiv(now()->getTimestamp(), 60), (int) $rows->max('minute'));
            $limit = $rules[$subject][1]['day'];
            $left = max(0, $limit - (int) $rows[$subject]->day_count);
            foreach ($rules as $key => [$scope, $rule]) {
                $row = $rows[$key];
                $recent = (int) $row->minute === $minute ? (int) $row->minute_count : 0;
                $period = $row->day_count >= $rule['day'] ? 'day' : ($recent >= $rule['minute'] ? 'minute' : null);
                if ($period) {
                    $reason = ($scope === $audience ? 'own' : $scope).'_'.$period;
                    return ['allowed' => false, 'reason' => $reason, 'limit' => $limit, 'remaining' => $left,
                        'id' => self::log($audience, $subject, 'limited', $reason, $now)];
                }
            }
            foreach ($rows as $row) {
                DB::table('ai_usage_limits')->where('id', $row->id)->update([
                    'day_count' => $row->day_count + 1,
                    'minute_count' => (int) $row->minute === $minute ? $row->minute_count + 1 : 1,
                    'minute' => $minute,
                ]);
            }

            // In the same transaction, and dated like the limit, so a returned turn goes back to the right day.
            return ['allowed' => true, 'reason' => null, 'limit' => $limit, 'remaining' => $left - 1,
                'id' => self::log($audience, $subject, 'pending', null, $now)];
        }, 3);
    }

    /** Record how the reserved turn ended. Only the first report counts. */
    public static function finish(int $id, string $outcome, ?string $detail, int $calls, int $in, int $out): bool
    {
        return DB::transaction(function () use ($id, $outcome, $detail, $calls, $in, $out) {
            $done = DB::table('ai_usage_logs')->where('id', $id)->where('outcome', 'pending')
                ->update(['outcome' => $outcome, 'detail' => $detail, 'calls' => $calls, 'tokens_in' => $in, 'tokens_out' => $out]);
            // The customer got no answer, so give the turn back. The site limit still counts the call.
            if ($done && $outcome === 'failed') {
                $row = DB::table('ai_usage_logs')->find($id);
                DB::table('ai_usage_limits')->where('subject', $row->subject)->where('day', substr($row->created_at, 0, 10))
                    ->where('day_count', '>', 0)->decrement('day_count');
            }

            return $done === 1;
        }, 3);
    }

    /** An answer that did not need Gemini. It uses no turn. */
    public static function canned(?User $user, string $visitor, string $detail): void
    {
        [$audience, $subject] = self::who($user, $visitor);
        self::log($audience, $subject, 'canned', $detail);
    }

    public static function summary(int $days): array
    {
        $start = today()->subDays($days - 1);
        $sum = "COUNT(*) AS questions, SUM(calls) AS calls, SUM(tokens_in) AS tokens_in, SUM(tokens_out) AS tokens_out"
            .implode('', array_map(fn ($o) => ", SUM(CASE WHEN outcome = '$o' THEN 1 ELSE 0 END) AS $o", ['answered', 'canned', 'refused', 'limited', 'failed']))
            .implode('', array_map(fn ($a) => ", SUM(CASE WHEN audience = '$a' THEN 1 ELSE 0 END) AS {$a}s", ['guest', 'user', 'admin']));
        $rows = DB::table('ai_usage_logs')->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) AS day, '.$sum)->groupByRaw('DATE(created_at)')->get()->keyBy('day');
        $price = config('ai.price');
        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->copy()->addDays($i)->toDateString();
            $item = ['day' => $day];
            foreach (['questions', 'calls', 'tokens_in', 'tokens_out', 'answered', 'canned', 'refused', 'limited', 'failed', 'guests', 'users', 'admins'] as $field) {
                $item[$field] = (int) ($rows[$day]->$field ?? 0);
            }
            $item['cost_vnd'] = round(($item['tokens_in'] * $price['in'] + $item['tokens_out'] * $price['out']) / 1e6 * $price['vnd'], 2);
            $series[] = $item;
        }

        return [
            'today' => end($series),
            'days' => $series,
            'details' => DB::table('ai_usage_logs')->where('created_at', '>=', $start)->whereNotNull('detail')
                ->selectRaw('outcome, detail, COUNT(*) AS total')->groupBy('outcome', 'detail')->orderByDesc('total')->orderBy('detail')->limit(30)->get()
                ->map(fn ($row) => ['outcome' => $row->outcome, 'detail' => $row->detail, 'total' => (int) $row->total]),
            'limits' => config('ai.limits'),
            'site_used' => (int) DB::table('ai_usage_limits')->where('day', today()->toDateString())->where('subject', 'site')->value('day_count'),
            'price' => $price,
        ];
    }

    private static function log(string $audience, string $subject, string $outcome, ?string $detail, ?\DateTimeInterface $at = null): int
    {
        return DB::table('ai_usage_logs')->insertGetId([
            'created_at' => $at ?? now(), 'audience' => $audience, 'subject' => $subject, 'outcome' => $outcome, 'detail' => $detail,
        ]);
    }

    /** @return array{string, string} */
    private static function who(?User $user, string $visitor): array
    {
        return $user ? [$user->role === 'admin' ? 'admin' : 'user', self::hash('user:'.$user->id)]
            : ['guest', self::hash('visitor:'.$visitor)];
    }

    private static function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
