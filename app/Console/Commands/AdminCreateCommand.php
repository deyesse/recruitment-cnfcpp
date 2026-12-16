<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\SecurityAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class AdminCreateCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:create
                            {--name= : Nom complet de l\'administrateur}
                            {--email= : Adresse email de l\'administrateur}
                            {--role=super_admin : Role (super_admin, admin, gestionnaire)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Créer ou mettre à jour un compte administrateur sécurisé (avec enrôlement FortiToken Mobile obligatoire au premier login)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Nom complet');
        $email = $this->option('email') ?: $this->ask('Adresse email');
        $role = $this->option('role') ?: $this->choice('Rôle', ['super_admin', 'admin', 'gestionnaire'], 0);

        if (! in_array($role, ['super_admin', 'admin', 'gestionnaire'], true)) {
            $this->error('Rôle invalide. Valeurs autorisées : super_admin, admin, gestionnaire.');

            return self::FAILURE;
        }

        $password = $this->secret('Mot de passe (min 12 caractères, majuscule, minuscule, chiffre, symbole)');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'role' => $role,
                'is_admin' => in_array($role, ['super_admin', 'admin'], true),
                'email_verified_at' => now(),
            ]
        );

        SecurityAudit::log('admin_created_via_cli', [
            'target_user_id' => $user->id,
            'target_email' => $user->email,
            'target_role' => $user->role,
        ], $user);

        $this->info("Compte [{$user->email}] ({$user->role}) prêt.");
        $this->warn('L\'enrôlement FortiToken Mobile (scan QR Code) sera exigé automatiquement lors de la prochaine connexion sur /admin.');

        return self::SUCCESS;
    }
}
