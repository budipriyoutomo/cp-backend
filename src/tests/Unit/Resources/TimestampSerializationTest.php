<?php

namespace Tests\Unit\Resources;

use App\Http\Resources\Production\WasteResource;
use App\Http\Resources\Sales\SalesDraftResource;
use App\Models\SalesHeader;
use App\Models\WasteRecord;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Server berjalan dalam UTC. Dulu resource mengirim jam tanpa offset
 * ("03:11:54", "2026-11-27 03:38:08"), lalu layar menampilkannya apa adanya.
 * Waste yang dicatat 10:11 WIB tampil 03:11, Sales Draft 10:38 tampil 03:38.
 *
 * Sekarang resource mengirim titik waktu ISO-8601 dengan offset, dan jam
 * dindingnya dibentuk di frontend (`lib/date-time.ts`).
 */
class TimestampSerializationTest extends TestCase
{
    private const UTC_MOMENT = '2026-11-27 03:11:54';

    private function assertIsWibTenEleven(?string $value): void
    {
        $this->assertNotNull($value);
        $this->assertMatchesRegularExpression('/[+-]\d{2}:\d{2}$|Z$/', $value, 'Waktu harus membawa offset.');
        $this->assertSame(
            '2026-11-27 10:11:54',
            Carbon::parse($value)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s')
        );
    }

    public function test_waste_recorded_at_is_sent_with_offset(): void
    {
        $record = (new WasteRecord)->forceFill([
            'recorded_at' => Carbon::parse(self::UTC_MOMENT, 'UTC'),
            'created_at'  => Carbon::parse(self::UTC_MOMENT, 'UTC'),
            'quantity'    => 1,
        ]);

        $data = (new WasteResource($record))->toArray(Request::create('/'));

        $this->assertIsWibTenEleven($data['recordedAt']);
        $this->assertIsWibTenEleven($data['created_at']);
    }

    public function test_sales_draft_created_at_is_sent_with_offset(): void
    {
        $header = (new SalesHeader)->forceFill([
            'date'       => '2026-11-27',
            'created_at' => Carbon::parse(self::UTC_MOMENT, 'UTC'),
            'updated_at' => Carbon::parse(self::UTC_MOMENT, 'UTC'),
        ]);

        $data = (new SalesDraftResource($header))->toArray(Request::create('/'));

        $this->assertIsWibTenEleven($data['created_at']);
        $this->assertIsWibTenEleven($data['updated_at']);
        $this->assertNull($data['deleted_at']);
    }
}
