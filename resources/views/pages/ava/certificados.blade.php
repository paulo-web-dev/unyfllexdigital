@extends('layouts.app')
@section('title', 'Meus certificados — Unyflex Digital')

@section('content')
<div class="scroll">

    <div class="page-head">
        <div>
            <div class="eyebrow">Conta</div>
            <h1>Meus certificados</h1>
            <p style="color:var(--fg-3); font-size:14px; margin:6px 0 0;">Certificados emitidos nas minisséries em que você foi aprovado(a) na prova. Cada um abre a versão para visualizar e imprimir em PDF.</p>
        </div>
    </div>

    @if($certificados->isEmpty())
        <div style="max-width:640px; padding:40px 28px; background:var(--bg-2); border:1px solid var(--line-2); border-radius:var(--r-lg); text-align:center;">
            <i data-lucide="award" style="width:40px; height:40px; stroke:var(--brand-300); fill:none; stroke-width:1.5;"></i>
            <h3 style="color:#fff; font-size:18px; margin:14px 0 6px;">Você ainda não tem certificados</h3>
            <p style="color:var(--fg-3); font-size:14px; margin:0;">Para emitir o certificado de uma temporada:</p>
            <ol style="text-align:left; display:inline-block; margin:14px auto 0; padding-left:20px; color:var(--fg-2); font-size:14px; line-height:1.7;">
                <li>Abra a minissérie e vá até a aba <strong>Prova</strong> da temporada.</li>
                <li>Acerte pelo menos <strong>70%</strong> das questões (pode refazer quantas vezes quiser).</li>
                <li>Clique em <strong>Emitir certificado</strong>. Ele aparece aqui e pode ser impresso ou salvo em PDF.</li>
            </ol>
            <p style="color:var(--fg-4); font-size:13px; margin:14px 0 0;">Cada temporada aprovada vale um certificado de 12 horas.</p>
            <div style="margin-top:18px;"><a href="{{ route('ava.cursos') }}" class="btn btn-primary">Ir para minhas minisséries</a></div>
        </div>
    @else
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(300px, 1fr)); gap:16px;">
            @foreach($certificados as $c)
                <div style="display:flex; flex-direction:column; gap:12px; padding:20px; background:var(--bg-2); border:1px solid var(--line-2); border-radius:var(--r-lg);">
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:10px;">
                        <span style="display:inline-flex; padding:3px 10px; border-radius:var(--r-pill); background:rgba(0,163,255,0.10); border:1px solid rgba(0,163,255,0.25); font-size:11px; font-weight:600; color:var(--brand-300);">
                            {{ ['minisserie' => 'Minissérie', 'gravado' => 'Curso Modular', 'livre' => 'Curso Livre Aprofundado'][$c->tipo] ?? 'Certificado' }}
                        </span>
                        <span style="font-size:11px; color:var(--fg-4); font-family:var(--font-mono);">nº {{ $c->numero }}</span>
                    </div>
                    <h3 style="font-size:15px; font-weight:700; color:#fff; margin:0; line-height:1.3;">{{ $c->titulo }}</h3>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                        <div style="background:var(--bg-1); border:1px solid var(--line-1); border-radius:9px; padding:8px 10px;">
                            <small style="display:block; font-size:10px; letter-spacing:.1em; text-transform:uppercase; color:var(--fg-4); font-weight:700;">Carga horária</small>
                            <b style="color:#fff; font-size:14px;">{{ $c->horas }} horas</b>
                        </div>
                        <div style="background:var(--bg-1); border:1px solid var(--line-1); border-radius:9px; padding:8px 10px;">
                            <small style="display:block; font-size:10px; letter-spacing:.1em; text-transform:uppercase; color:var(--fg-4); font-weight:700;">Concluído em</small>
                            <b style="color:#fff; font-size:14px;">{{ $c->concluidoEm->format('d/m/Y') }}</b>
                        </div>
                    </div>
                    <div style="font-size:11px; color:var(--fg-4); font-family:var(--font-mono); word-break:break-all;" title="Código de autenticidade">{{ $c->token }}</div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:auto;">
                        @if($c->url)
                            <a href="{{ $c->url }}" target="_blank" rel="noopener" class="btn btn-primary">Ver / imprimir</a>
                        @else
                            <span style="color:var(--fg-4); font-size:13px;">Curso indisponível no momento.</span>
                        @endif
                        <a href="{{ $c->urlValidar }}" target="_blank" rel="noopener" class="btn btn-ghost">Validação pública</a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

</div>
@endsection
