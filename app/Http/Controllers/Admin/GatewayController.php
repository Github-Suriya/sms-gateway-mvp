<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeviceUpdateRequest;
use App\Http\Requests\MessageRequest;
use App\Http\Requests\SettingsRequest;
use App\Http\Requests\SuppressionRequest;
use App\Models\GatewayDevice;
use App\Models\SmsMessage;
use App\Services\Audit;
use App\Services\DevicePairingService;
use App\Services\GatewaySettings;
use App\Services\SmsDispatchService;
use App\Services\SmsStateMachine;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class GatewayController extends Controller
{
    private function renderLive(Request $request, string $view, array $data, array $regions)
    {
        if ($request->boolean('live')) {
            return response()->json(['updated_at' => now()->toISOString(), 'regions' => collect($regions)->map(fn ($partial) => view($partial, $data)->render())]);
        }

        return view($view, $data);
    }

    public function dashboard(Request $r, GatewaySettings $settings)
    {
        $data = ['devices' => GatewayDevice::whereNull('revoked_at')->latest()->get(), 'counts' => SmsMessage::where('created_by', $r->user()->id)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status'), 'settings' => $settings->get()];

        return $this->renderLive($r, 'admin.dashboard', $data, ['overview' => 'admin.partials.overview']);
    }

    public function devices(Request $r)
    {
        $data = ['devices' => GatewayDevice::query()->when($r->query('state') === 'active', fn ($q) => $q->whereNull('revoked_at'))->when($r->query('state') === 'revoked', fn ($q) => $q->whereNotNull('revoked_at'))->latest()->paginate(12)->appends($r->except('live'))];

        return $this->renderLive($r, 'admin.devices', $data, ['devices' => 'admin.partials.device-grid']);
    }

    public function editDevice(GatewayDevice $device)
    {
        return view('admin.device-edit', compact('device'));
    }

    public function updateDevice(DeviceUpdateRequest $r, GatewayDevice $device, DevicePairingService $service)
    {
        $service->update($device, $r->validated());

        return redirect()->route('devices')->with('status', 'Device settings saved.');
    }

    public function pair(Request $r, DevicePairingService $service)
    {
        $code = $service->challenge($r->user()->id);
        $payload = json_encode(['base_url' => rtrim(config('app.url'), '/').'/api/v1', 'pairing_code' => $code], JSON_UNESCAPED_SLASHES);
        $qr = (new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd)))->writeString($payload);

        return response()->view('admin.pair', ['code' => $code, 'qr' => $qr, 'baseUrl' => config('app.url')]);
    }

    public function revoke(GatewayDevice $device, DevicePairingService $service)
    {
        $service->revoke($device);

        return back()->with('status', 'Device revoked. In-flight jobs require review.');
    }

    public function messages(Request $r)
    {
        $data = ['messages' => SmsMessage::with(['device', 'requestedDevice'])->where('created_by', $r->user()->id)
            ->when($r->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($r->query('device'), fn ($q, $id) => $q->where(fn ($q) => $q->where('device_id', $id)->orWhere('requested_device_id', $id)))
            ->latest()->orderByDesc('id')->paginate(25)->appends($r->except('live')),
            'devices' => GatewayDevice::orderBy('display_name')->get()];

        return $this->renderLive($r, 'admin.messages', $data, ['messages' => 'admin.partials.message-table']);
    }

    public function compose(GatewaySettings $settings)
    {
        return view('admin.compose', ['settings' => $settings->get(), 'devices' => GatewayDevice::whereNull('revoked_at')->orderBy('display_name')->get()]);
    }

    public function store(MessageRequest $r, SmsDispatchService $service)
    {
        $m = $service->create($r->user()->id, $r->validated('idempotency_key'), $r->safe()->only(['destination_e164', 'body', 'consent_reference', 'requested_device_id']));
        if ($r->is('api/*')) {
            return response()->json(['id' => $m->id, 'status' => $m->status, 'created_at' => $m->created_at->toISOString()], 201);
        }

        return redirect()->route('messages.show', $m)->with('status', 'Message queued.');
    }

    public function show(Request $r, SmsMessage $message)
    {
        Gate::authorize('view', $message);

        $message->load(['device', 'requestedDevice']);

        return $this->renderLive($r, 'admin.message', ['message' => $message], ['message-status' => 'admin.partials.message-status', 'message-events' => 'admin.partials.message-events']);
    }

    public function cancel(SmsMessage $message, SmsStateMachine $service)
    {
        Gate::authorize('cancel', $message);
        $service->cancel($message);

        return back()->with('status', 'Message cancelled.');
    }

    public function settings(GatewaySettings $service)
    {
        return view('admin.settings', ['settings' => $service->get()]);
    }

    public function saveSettings(SettingsRequest $r, GatewaySettings $service)
    {
        $data = $r->validated();
        foreach (['daily_cap', 'min_spacing_seconds', 'poll_interval_seconds', 'heartbeat_interval_seconds', 'retention_days', 'body_max_chars'] as $key) {
            $data[$key] = (int) $data[$key];
        }
        $data['sending_enabled'] = $r->boolean('sending_enabled');
        $service->save($data);

        return back()->with('status', 'Settings saved.');
    }

    public function suppressions()
    {
        return view('admin.suppressions', ['numbers' => DB::table('suppressed_numbers')->latest()->paginate(25)]);
    }

    public function suppress(SuppressionRequest $r, GatewaySettings $settings)
    {
        DB::transaction(function () use ($r, $settings) {
            $settings->locked();
            DB::table('suppressed_numbers')->updateOrInsert(['destination_e164' => $r->validated('destination_e164')], ['reason' => $r->validated('reason'), 'created_at' => now(), 'updated_at' => now()]);
            Audit::record('suppression.added');
        });

        return back()->with('status', 'Recipient suppressed. Queued and unstarted sends are blocked.');
    }

    public function unsuppress(string $id, GatewaySettings $settings)
    {
        DB::transaction(function () use ($id, $settings) {
            $settings->locked();
            DB::table('suppressed_numbers')->where('id', $id)->delete();
            Audit::record('suppression.removed', 'suppression', $id);
        });

        return back()->with('status', 'Suppression removed. Record fresh consent before sending.');
    }

    public function audit()
    {
        return view('admin.audit', ['logs' => DB::table('audit_logs')->orderByDesc('id')->paginate(50)]);
    }
}
