<?php

use App\Http\Controllers\AttendanceDeviceController;
use Illuminate\Support\Facades\Route;

// Called by attendance devices. The paths are fixed by the device, and some models add ".aspx".
// The placeholders need different names, because routes with the same path replace each other.
Route::get('/iclock/{cdata}',  [AttendanceDeviceController::class, 'hello'])->where('cdata', 'cdata(\.aspx)?');
Route::post('/iclock/{cdata}', [AttendanceDeviceController::class, 'upload'])->where('cdata', 'cdata(\.aspx)?');
Route::match(['get', 'post'], '/iclock/{call}', [AttendanceDeviceController::class, 'idle'])->where('call', '(getrequest|devicecmd|ping)(\.aspx)?');
