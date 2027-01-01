<?php

namespace App\Jobs;

use App\Services\StoreBuyerSmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** One SMS to the customer of a reseller's store: a new order, or (with a transition) a status change. */
class SendStoreBuyerSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** An SMS is not safe to repeat, so a failed one is not retried. */
    public int $tries = 1;

    public function __construct(public int $orderId, public ?int $transitionId = null) {}

    public function handle(StoreBuyerSmsService $sms): void
    {
        $sms->send($this->orderId, $this->transitionId);
    }
}
