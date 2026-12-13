<?php

namespace App\Http\Controllers\ActivityPub;

use App\Exceptions\InvalidSignature;
use App\Http\Controllers\Controller;
use App\Jobs\AcceptFollow;
use App\Models\ApActivity;
use App\Models\Follower;
use App\Services\ActivityPub;
use App\Services\HttpSignature;
use App\Services\RemoteActors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $activity = json_decode($request->getContent(), true);

        if (! is_array($activity) || ! is_string($activity['type'] ?? null)) {
            return $this->respond(null, null, false, 'rejected', 400, 'Body is not an ActivityStreams activity.');
        }

        $actor = self::idOf($activity['actor'] ?? null);

        if ($activity['type'] === 'Delete' && ! Follower::where('actor_url', $actor)->exists()) {
            return response()->json(['status' => 'ignored'], 202);
        }

        try {
            $signer = HttpSignature::verify($request);
        } catch (InvalidSignature $e) {
            return $this->respond($activity, $actor, false, 'rejected', 401, $e->getMessage());
        }

        if ($signer !== $actor) {
            return $this->respond($activity, $actor, false, 'rejected', 401,
                "Signed by {$signer}, but the activity's actor is {$actor}.");
        }

        $status = match ($activity['type']) {
            'Follow' => $this->follow($activity, $actor),
            'Undo' => $this->undo($activity, $actor),
            default => 'ignored',
        };

        return $this->respond($activity, $actor, true, $status, 202);
    }

    private function follow(array $activity, string $actor): string
    {
        if (self::idOf($activity['object'] ?? null) !== ActivityPub::actorUrl()) {
            return 'ignored';
        }

        $remote = RemoteActors::get($actor);

        if (! is_string($remote['inbox'] ?? null)) {
            return 'rejected';
        }

        $follower = Follower::updateOrCreate(
            ['actor_url' => $actor],
            [
                'inbox_url' => $remote['inbox'],
                'shared_inbox_url' => $remote['endpoints']['sharedInbox'] ?? null,
                'follow_activity_id' => self::idOf($activity['id'] ?? null),
            ],
        );

        AcceptFollow::dispatch($follower, $activity);

        return 'processed';
    }

    private function undo(array $activity, string $actor): string
    {
        $object = $activity['object'] ?? null;
        $isFollow = (is_array($object) && ($object['type'] ?? null) === 'Follow')
            || Follower::where('follow_activity_id', self::idOf($object))->exists();

        if (! $isFollow) {
            return 'ignored';
        }

        Follower::where('actor_url', $actor)->delete();

        return 'processed';
    }

    private function respond(?array $activity, ?string $actor, bool $signatureValid, string $status, int $code, ?string $error = null): JsonResponse
    {
        $cut = fn (?string $value) => $value === null ? null : mb_substr($value, 0, 500);

        ApActivity::create([
            'type' => $cut(is_string($activity['type'] ?? null) ? $activity['type'] : 'unknown'),
            'activity_id' => $cut(self::idOf($activity['id'] ?? null)),
            'actor_url' => $cut($actor),
            'signature_valid' => $signatureValid,
            'status' => $status,
            'error' => $error,
            'payload' => $activity,
        ]);

        return response()->json(array_filter(['status' => $status, 'error' => $error]), $code);
    }

    private static function idOf(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        return is_array($value) && is_string($value['id'] ?? null) ? $value['id'] : null;
    }
}
