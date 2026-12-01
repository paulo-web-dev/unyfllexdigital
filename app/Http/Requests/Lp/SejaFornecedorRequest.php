<?php

namespace App\Http\Requests\Lp;

use App\Rules\CnpjValido;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Pré-inscrição da LP "Seja Fornecedor". Espelha a validação do JavaScript do protótipo.
 * Honeypot ("site" preenchido): finge sucesso (obrigado sem flash) e nada é gravado.
 * Erros voltam para a mesma URL (com as UTMs da query) na âncora #inscricao, com os valores.
 */
class SejaFornecedorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (trim((string) $this->input('site', '')) !== '') {
            throw new HttpResponseException(redirect()->route('lp.sejafornecedor.obrigado'));
        }
        $this->merge([
            'nome' => trim((string) $this->input('nome')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'empresa' => trim((string) $this->input('empresa')),
            'cidade' => trim((string) $this->input('cidade')),
            'cnpj' => trim((string) $this->input('cnpj')) ?: null,
            'segmento' => trim((string) $this->input('segmento')) ?: null,
        ]);
    }

    public function rules(): array
    {
        $texto = ['nullable', 'string', 'max:255'];

        return [
            'nome' => ['required', 'string', 'min:3', 'max:150'],
            'whatsapp' => ['required', 'string', 'max:25', function ($attr, $valor, $fail) {
                $d = preg_replace('/\D/', '', (string) $valor);
                if (! in_array(strlen($d), [10, 11], true)) {
                    $fail('Informe um WhatsApp com DDD.');
                }
            }],
            'email' => ['required', 'string', 'max:190', 'email', 'regex:/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/'],
            'empresa' => ['required', 'string', 'min:2', 'max:190'],
            'cidade' => ['required', 'string', 'min:2', 'max:120'],
            'cnpj' => ['nullable', 'string', 'max:20', new CnpjValido],
            'plano' => ['required', Rule::in(array_keys((array) config('lp_sejafornecedor.planos')))],
            'segmento' => ['nullable', 'string', 'max:190'],
            'utm_source' => $texto, 'utm_medium' => $texto, 'utm_campaign' => $texto,
            'utm_id' => $texto, 'utm_term' => $texto, 'utm_content' => $texto,
            'fbclid' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'nome.*' => 'Informe seu nome.',
            'whatsapp.required' => 'Informe um WhatsApp com DDD.',
            'whatsapp.max' => 'Informe um WhatsApp com DDD.',
            'email.*' => 'Informe um e-mail válido.',
            'empresa.*' => 'Informe a empresa.',
            'cidade.*' => 'Informe a cidade.',
            'cnpj.*' => 'CNPJ inválido.',
            'plano.*' => 'Escolha uma opção.',
        ];
    }

    /** Volta para a página de onde veio (mantém as UTMs da query), direto no formulário. */
    protected function getRedirectUrl()
    {
        $anterior = url()->previous();
        $lp = route('lp.sejafornecedor.index');
        $base = str_starts_with($anterior, $lp) ? strtok($anterior, '#') : $lp;

        return $base.'#inscricao';
    }
}
