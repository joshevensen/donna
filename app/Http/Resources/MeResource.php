<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the web app needs to know about the one user and this server.
 *
 * @mixin User
 */
class MeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $publicKey = config('donna.push.vapid.public_key');
        $configured = filled($publicKey) && filled(config('donna.push.vapid.private_key'));

        return [
            'name' => $this->name,
            'timezone' => config('donna.timezone'),
            // Whether Donna is in discussion mode: she talks things through and changes nothing.
            'discussion' => $this->discussion_mode,
            // Whether Donna is in eval mode: reviewing her own work, and nothing said becomes memory.
            'eval' => $this->eval_mode,
            'push' => [
                // Whether this device is subscribed is the browser's to say, not the server's.
                'configured' => $configured,
                'public_key' => $configured ? $publicKey : null,
            ],
        ];
    }
}
