// Simulação do workflow coleta-uf (PNCP e Laravel falsos). Uso: node tests/dados-gerenciais/n8n/simular-uf.mjs docs/dados-gerenciais/n8n/coleta-uf.json
import fs from 'fs';
const wf = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const code = (n) => wf.nodes.find((x) => x.name === n).parameters.jsCode;
const AsyncFn = Object.getPrototypeOf(async function () {}).constructor;
const prep = new AsyncFn('$input', '$', code('Preparar estado'));
const passo = new AsyncFn('$input', '$', code('Executar passo'));

function rodar(cursor, { falharEm = -1, com429 = false } = {}) {
  const lotes = []; const recalculos = []; const urls = []; let deu429 = false; let restantes = 2;
  const helpers = { httpRequest: async (o) => {
    urls.push(o.url + (o.qs ? '?' + new URLSearchParams(o.qs) : ''));
    if (o.url.includes('/contratacoes/publicacao')) {
      if (com429 && !deu429) { deu429 = true; return { statusCode: 429, body: 'Too Many Requests' }; }
      if (o.qs.codigoModalidadeContratacao !== 8) return { statusCode: 204, body: null };
      const p = o.qs.pagina;
      return { statusCode: 200, body: { totalPaginas: 2, data: [
        { orgaoEntidade: { cnpj: 'M' + p, esferaId: 'M' }, unidadeOrgao: { ufSigla: 'PR', codigoIbge: '4115804' }, anoCompra: 2026, sequencialCompra: p },
        { orgaoEntidade: { cnpj: 'E' + p, esferaId: 'E' }, unidadeOrgao: { ufSigla: 'PR', codigoIbge: '4106902' }, anoCompra: 2026, sequencialCompra: 100 + p },
        { orgaoEntidade: { cnpj: 'S' + p, esferaId: 'M' }, unidadeOrgao: { ufSigla: 'SC', codigoIbge: '4205407' }, anoCompra: 2026, sequencialCompra: 200 + p },
      ] } };
    }
    if (o.url.endsWith('/itens')) return { statusCode: 200, body: [{ numeroItem: 1, temResultado: true }] };
    if (o.url.endsWith('/resultados')) return { statusCode: 200, body: [{ tipoPessoa: 'PF', niFornecedor: '123', nomeRazaoSocialFornecedor: 'X', valorTotalHomologado: 1 }] };
    if (o.url.endsWith('/lote')) { if (lotes.length === falharEm) return { statusCode: 409, body: { erro: 'cancelada' } }; lotes.push(o.body); return { statusCode: 200, body: { ok: true } }; }
    if (o.url.endsWith('/recalcular')) { recalculos.push(o.body); restantes = Math.max(0, restantes - 1); return { statusCode: 200, body: { total: 2, processados: 1, restantes } }; }
    throw new Error('url inesperada ' + o.url);
  } };
  const payload = { coleta_id: 7, execucao_id: 9, uf: 'PR', ano: 2026, mes: 1, cursor,
    meses: [{ inicio: '20260101', fim: '20260131' }], modalidades: [8, 9], esferas: ['M'], tamanho_pagina_contratacoes: 50, pausa_ms: 0,
    callbacks: { lote: 'http://l/lote', recalcular: 'http://l/coletas/7/recalcular', concluida: 'http://l/c', erro: 'http://l/e' } };
  const $ = () => ({ first: () => ({ json: { headers: { 'x-webhook-secret': 's' } } }) });
  return (async () => {
    let out = (await prep.call({}, { first: () => ({ json: { body: payload } }) }, $))[0].json;
    let voltas = 0;
    while (!out.fim && voltas++ < 100) out = (await passo.call({ helpers }, { first: () => ({ json: out }) }, $))[0].json;
    return { lotes, recalculos, urls, out };
  })();
}

const ok = (c, m) => { console.log((c ? 'ok    ' : 'FALHA ') + m); if (!c) process.exitCode = 1; };
let r = await rodar(null);
ok(r.lotes.length === 3, 'contratações: modalidade 8 com 2 páginas + modalidade 9 vazia = 3 lotes');
const pub = r.urls.filter((u) => u.includes('/contratacoes/publicacao'));
ok(pub.every((u) => u.includes('uf=PR') && !u.includes('codigoMunicipioIbge') && u.includes('tamanhoPagina=50')), 'listagem por uf=PR, sem codigoMunicipioIbge, 50 por página');
ok(!r.urls.some((u) => u.includes('/contratos') || u.includes('/orgaos?') || u.endsWith('/orgaos')), 'sem etapa de contratos e sem GET de órgãos');
const itens = r.urls.filter((u) => u.includes('/itens') && !u.includes('/resultados'));
ok(itens.length === 2 && itens.every((u) => u.includes('/orgaos/M')), 'itens só das contratações municipais da própria UF (estadual e SC sem itens)');
ok(r.recalculos.length === 2 && r.out.fim === true, 'recálculo chamado até restantes = 0 e então termina');
ok(r.lotes[0].contratacoes.length === 3, 'lote leva todas as contratações (o Laravel descarta outra esfera/UF)');
ok(!JSON.stringify(r.lotes).includes('"123"') && !JSON.stringify(r.lotes).includes('"X"'), 'PF removida dos resultados');
r = await rodar({ etapa: 'contratacoes', mes_idx: 0, modalidade_idx: 0, pagina: 1, total_paginas: 2 });
ok(r.lotes.length === 2 && r.lotes[0].cursor.pagina === 2, 'retomada continua na página seguinte');
r = await rodar({ etapa: 'recalculo', municipios: ['1'], feitos: 0 });
ok(r.lotes.length === 0 && r.recalculos.length === 2, 'retomada no recálculo vai direto para /recalcular');
r = await rodar(null, { com429: true });
ok(r.lotes[0].pncp_429 === 1 && r.lotes[1].pncp_429 === 0, '429 do PNCP contado e informado uma vez no callback seguinte');
let erro = null; try { await rodar(null, { falharEm: 1 }); } catch (e) { erro = e.message; }
ok(erro && erro.includes('409'), '409 do Laravel interrompe · ' + erro);
