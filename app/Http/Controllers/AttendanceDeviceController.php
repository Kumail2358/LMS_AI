<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDevice;
use App\Models\StaffScan;
use App\Services\StaffScans;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * ZKTeco's push protocol, which the devices call "ADMS" or "Cloud Server". A device knows only the
 * server's address, so these paths and answers are fixed by the device. It cannot sign in either:
 * its serial number is all that tells it apart. Scans from devices nobody added get an error,
 * and the device keeps them.
 */
class AttendanceDeviceController extends Controller
{
    /** The first call: the device asks how it should work. */
    public function hello(Request $request): Response
    {
        $device = $this->device($request);
        $offset = now()->utcOffset();

        return $this->answer(implode("\n", array_filter([
            "GET OPTION FROM: {$device->serial}",
            "Stamp={$device->stamp}",
            "ATTLOGStamp={$device->stamp}",
            'OpStamp=9999',
            'ErrorDelay=60',
            'Delay=30',
            'TransTimes=00:00;14:05',
            'TransInterval=1',
            'TransFlag=1000000000', // attendance only
            $offset % 60 === 0 ? 'TimeZone=' . intdiv($offset, 60) : null,
            'Realtime=1',
            'Encrypt=0',
        ])));
    }

    public function upload(Request $request, StaffScans $scans): Response
    {
        $device = $this->device($request);
        $lines  = array_filter(preg_split('/\r\n|\r|\n/', $request->getContent()), fn (string $line) => trim($line) !== '');

        // Fingerprints, photos and the device's own log are never stored, but it has to hear that they arrived.
        if (strtoupper((string) $request->query('table')) === 'ATTLOG') {
            $scans->receive($device, array_values(array_filter(array_map($this->readScan(...), $lines))));

            $stamp = (string) $request->query('Stamp');
            if (preg_match('/^\d{1,30}$/', $stamp)) {
                $device->update(['stamp' => $stamp]);
            }
        }

        // Counts unreadable lines too, or the device would send them for ever.
        return $this->answer('OK: ' . count($lines));
    }

    /** The device asks every few seconds if there is something to do. There never is. */
    public function idle(Request $request): Response
    {
        $this->device($request);

        return $this->answer('OK');
    }

    /** @return array{number: string, at: Carbon}|null from "7 <tab> 2026-12-24 08:01:12 <tab> 0 <tab> 1 ..." */
    private function readScan(string $line): ?array
    {
        [$number, $time] = array_map(trim(...), explode("\t", $line)) + ['', ''];
        if (!preg_match('/^[A-Za-z0-9]{1,24}$/', $number) || !Carbon::hasFormat($time, 'Y-m-d H:i:s')) {
            return null;
        }

        return ['number' => StaffScan::normalise($number), 'at' => Carbon::createFromFormat('Y-m-d H:i:s', $time)];
    }

    private function device(Request $request): AttendanceDevice
    {
        $device = AttendanceDevice::where('serial', (string) $request->query('SN'))->firstOrFail();
        if (!$device->last_seen_at?->gt(now()->subMinute())) {
            $device->update(['last_seen_at' => now()]);
        }

        return $device;
    }

    private function answer(string $text): Response
    {
        return response($text . "\n")->header('Content-Type', 'text/plain');
    }
}
