<?php

namespace Tests\Feature\Ops;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Writes failed_jobs rows the way the queue's failer does. */
final class OpsKit
{
    public static function failJob(?CarbonImmutable $at = null, string $job = 'App\\Domain\\Notifications\\Listeners\\NotifyCustomerOfOrderStatus'): string
    {
        $uuid = (string) Str::uuid();

        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => (string) json_encode([
                'uuid' => $uuid,
                'displayName' => $job,
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'maxTries' => 3,
                'attempts' => 3,
                'data' => ['commandName' => $job, 'command' => 'O:8:"stdClass":0:{}'],
            ]),
            'exception' => "RuntimeException: FCM answered 503 for token abc in /app/Push.php:12\n#0 stack frame",
            'failed_at' => ($at ?? CarbonImmutable::now())->format('Y-m-d H:i:s'),
        ]);

        return $uuid;
    }
}
