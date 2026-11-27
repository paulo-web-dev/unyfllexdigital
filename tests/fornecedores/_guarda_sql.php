<?php
// Trava de testes: emula a regra ONLY_FULL_GROUP_BY do MySQL 8 sobre TODA consulta executada.
// SQLite e MariaDB 10.4 aceitam "GROUP BY x ORDER BY y" (y fora do GROUP BY); o MySQL 8 recusa
// (erro 1055). Analisa só o nível de cima da consulta (subconsultas e argumentos de função
// viram "()"), então withCount/exists em subconsulta não geram falso positivo.

function forn_nivel_topo(string $sql): string
{
    $sql = preg_replace("/'(?:[^'\\\\]|\\\\.)*'/", "''", $sql); // literais
    $out = '';
    $prof = 0;
    foreach (str_split($sql) as $ch) {
        if ($ch === '(') { if ($prof === 0) { $out .= '('; } $prof++; continue; }
        if ($ch === ')') { $prof--; if ($prof === 0) { $out .= ')'; } continue; }
        if ($prof === 0) { $out .= $ch; }
    }

    return strtolower(preg_replace('/\s+/', ' ', $out));
}

function forn_nome_coluna(string $expr): string
{
    $e = trim(preg_replace('/\s+(asc|desc)\s*$/i', '', trim($expr)));

    return str_replace(['`', '"', '[', ']'], '', $e);
}

/** Devolve a descrição da violação, ou null se a consulta é aceita pelo MySQL 8. */
function forn_violacao_full_group_by(string $sql): ?string
{
    $t = forn_nivel_topo($sql);
    if (! preg_match('/^\s*select /', $t) || ! preg_match('/ order by (.+?)(?: limit | offset | for update|$)/', $t, $mo)) {
        return null;
    }
    $selectParte = preg_match('/^\s*select (.*?) from /', $t, $ms) ? $ms[1] : '';
    $temAgregado = (bool) preg_match('/\b(count|sum|max|min|avg|group_concat)\s*\(\)/', $selectParte);
    $temGroup = (bool) preg_match('/ group by (.+?)(?: having | order by | limit |$)/', $t, $mg);
    if (! $temAgregado && ! $temGroup) {
        return null;
    }

    $grupo = $temGroup ? array_map('forn_nome_coluna', explode(',', $mg[1])) : [];
    $aliases = preg_match_all('/ as ([a-z0-9_"`]+)/', $selectParte, $ma) ? array_map('forn_nome_coluna', $ma[1]) : [];
    foreach (explode(',', $mo[1]) as $ord) {
        $c = forn_nome_coluna($ord);
        if ($c === '' || preg_match('/\b(count|sum|max|min|avg)\s*\(\)/', $c)) {
            continue;
        }
        $curto = str_contains($c, '.') ? substr($c, strrpos($c, '.') + 1) : $c;
        $noGrupo = in_array($c, $grupo, true) || in_array($curto, array_map(fn ($g) => str_contains($g, '.') ? substr($g, strrpos($g, '.') + 1) : $g, $grupo), true);
        if (! $noGrupo && ! in_array($curto, $aliases, true)) {
            return "ORDER BY '{$c}' fora do GROUP BY".($temGroup ? '' : ' (agregação sem GROUP BY)');
        }
    }

    return null;
}

// Liga a escuta (chamar depois de configurar a conexão).
$GLOBALS['forn_violacoes_sql'] = [];
Illuminate\Support\Facades\DB::listen(function ($q) {
    if ($v = forn_violacao_full_group_by($q->sql)) {
        $GLOBALS['forn_violacoes_sql'][$v.' :: '.$q->sql] = true;
    }
});

/** Ao fim do teste: autoteste da trava + nenhuma violação nas consultas reais. */
function forn_conferir_full_group_by(): void
{
    $erroProducao = 'select status, COUNT(*) as n from forn_rota_itens where rota_id = 1 and rota_id is not null group by status order by ordem asc, id asc';
    ok(forn_violacao_full_group_by($erroProducao) !== null, 'trava ONLY_FULL_GROUP_BY reconhece a SQL do erro de produção');
    ok(forn_violacao_full_group_by('select status, COUNT(*) as n from `forn_rota_itens` where `rota_id` = 1 group by `status`') === null
        && forn_violacao_full_group_by('select etapa, COUNT(*) as n from forn_leads group by etapa order by n desc') === null
        && forn_violacao_full_group_by('select "forn_leads".*, (select count(*) from x where y order by z) as c from "forn_leads" order by "score" desc') === null,
        'trava não acusa consultas válidas (agrupadas sem ORDER BY, ordem por alias, subconsulta)');
    $v = array_keys($GLOBALS['forn_violacoes_sql']);
    ok($v === [], 'nenhuma consulta executada viola ONLY_FULL_GROUP_BY (MySQL 8)'.($v ? ":\n        - ".implode("\n        - ", array_slice($v, 0, 10)) : ''));
}
