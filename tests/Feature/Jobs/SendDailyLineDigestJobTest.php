<?php

namespace Tests\Feature\Jobs;

use App\Jobs\SendDailyLineDigestJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SendDailyLineDigestJobTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_sent_key_uses_design_prefix_and_expires_at_next_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:05:00', 'Asia/Tokyo'));

        $job = new SendDailyLineDigestJob;
        $job->markSent('U1234567890', '2026-11-27');

        $key = 'line:digest:'.hash('sha256', 'U1234567890').':2026-11-27';

        $this->assertTrue(Cache::has($key));
        $this->assertFalse(Cache::has('line-digest:sent:'.hash('sha256', 'U1234567890').':2026-11-27'));

        $this->travelTo(CarbonImmutable::parse('2026-11-27 23:59:59', 'Asia/Tokyo'));
        $this->assertTrue(Cache::has($key));

        $this->travelTo(CarbonImmutable::parse('2026-11-28 00:00:01', 'Asia/Tokyo'));
        $this->assertFalse(Cache::has($key));
    }

    public function test_same_day_second_run_does_not_send_again(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:05:00', 'Asia/Tokyo'));

        $job = new SendDailyLineDigestJob;
        $sent = 0;

        for ($run = 0; $run < 2; $run++) {
            if ($job->hasSent('U1234567890', '2026-11-27')) {
                continue;
            }

            $sent++;
            $job->markSent('U1234567890', '2026-11-27');
        }

        $this->assertSame(1, $sent);
    }
}
