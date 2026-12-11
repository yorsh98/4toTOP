<?php

namespace Database\Seeders;

use App\Models\MailRecipient;
use Illuminate\Database\Seeder;

class MailRecipientSeeder extends Seeder
{
    /**
     * Carga los destinatarios de correo desde un archivo privado que no se versiona.
     *
     * El archivo database/seeders/private/mail_recipients.php debe devolver un arreglo
     * de filas con las llaves 'nombre', 'email' y 'orden'.
     */
    public function run(): void
    {
        $path = database_path('seeders/private/mail_recipients.php');

        if (! is_file($path)) {
            $this->command?->warn("MailRecipientSeeder: no se encontró {$path}; no se cargaron destinatarios.");

            return;
        }

        $rows = require $path;

        if (! is_array($rows)) {
            throw new \RuntimeException("El archivo {$path} debe devolver un arreglo de destinatarios.");
        }

        foreach ($rows as $r) {
            MailRecipient::updateOrCreate(
                ['email' => $r['email']],
                [
                    'nombre' => $r['nombre'] ?? null,
                    'activo' => true,
                    'orden' => $r['orden'] ?? null,
                ]
            );
        }
    }
}
