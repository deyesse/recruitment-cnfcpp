<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\SecurityAudit;
use Illuminate\Console\Command;

class AdminResetTwoFactorCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:reset-2fa {email : Adresse email du compte administrateur}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Réinitialiser la double authentification FortiToken Mobile d\'un compte administrateur';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("Aucun utilisateur trouvé avec l'email : {$email}");

            return self::FAILURE;
        }

        $user->resetFortiToken();

        SecurityAudit::log('fortitoken_reset_via_cli', [
            'target_user_id' => $user->id,
            'target_email' => $user->email,
        ], $user);

        $this->info("FortiToken 2FA réinitialisé pour {$user->email}.");
        $this->warn('L\'utilisateur devra scanner un nouveau QR Code dans FortiToken Mobile lors de sa prochaine connexion sur /admin.');

        return self::SUCCESS;
    }
}
