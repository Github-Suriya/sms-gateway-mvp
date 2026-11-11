<?php

namespace App\Http\Middleware;

use App\Exceptions\ProtocolException;
use App\Models\GatewayDevice;
use Closure;
use Illuminate\Http\Request;

class DeviceAuthenticate
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        $device = $token ? GatewayDevice::where('credential_hash', hash('sha256', $token))->first() : null;
        if (! $device) {
            throw new ProtocolException('UNAUTHORIZED', 401, 'Invalid device credential.');
        }
        if ($device->revoked_at) {
            throw new ProtocolException('DEVICE_REVOKED', 403, 'Device revoked.');
        }
        $request->attributes->set('device', $device);

        return $next($request);
    }
}
