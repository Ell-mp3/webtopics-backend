<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class GenerateActivityPubKeys extends Command
{
    protected $signature = 'ap:keys {--force : Overwrite the existing keypair}';

    protected $description = 'Generate the RSA keypair used to sign ActivityPub requests';

    public function handle(): int
    {
        $disk = Storage::disk('local');

        if ($disk->exists('activitypub/private.pem') && ! $this->option('force')) {
            $this->error('Keys already exist. Use --force to replace them (servers that cached the old key will reject new signatures for a while).');

            return self::FAILURE;
        }

        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        openssl_pkey_export($key, $privatePem);
        $publicPem = openssl_pkey_get_details($key)['key'];

        $disk->put('activitypub/private.pem', $privatePem);
        $disk->put('activitypub/public.pem', $publicPem);

        $this->info('Keypair written to '.$disk->path('activitypub'));

        return self::SUCCESS;
    }
}
