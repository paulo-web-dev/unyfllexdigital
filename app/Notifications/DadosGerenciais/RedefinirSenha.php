<?php

namespace App\Notifications\DadosGerenciais;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** E-mail de redefinição de senha do ambiente Dados Gerenciais (pt-BR). */
class RedefinirSenha extends Notification
{
    public function __construct(public string $token) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $url = route('dg.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        $minutos = config('auth.passwords.dados.expire', 60);

        return (new MailMessage)
            ->subject('Dados Gerenciais Unyflex Digital — redefinição de senha')
            ->greeting('Olá, '.strtok((string) $notifiable->nome, ' ').'!')
            ->line('Recebemos um pedido para redefinir a senha da sua conta no painel Dados Gerenciais Unyflex Digital.')
            ->action('Redefinir senha', $url)
            ->line("Este link expira em {$minutos} minutos.")
            ->line('Se você não pediu a redefinição, ignore este e-mail: sua senha continua a mesma.')
            ->salutation('Equipe Unyflex Digital');
    }
}
