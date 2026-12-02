// Simulação do workflow n8n (PNCP e Laravel falsos). Uso: node tests/dados-gerenciais/n8n/simular.mjs docs/dados-gerenciais/n8n/coleta-municipio.json
import fs from 'fs';
const wf = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const code = (n) => wf.nodes.find((x) => x.name === n).parameters.jsCode;
const AsyncFn = Object.getPrototypeOf(async function () {}).constructor;
const prep = new AsyncFn('$input', '$', code('Preparar estado'));
const passo = new AsyncFn('$input', '$', code('Executar passo'));

function rodar(cursor, falharEm = -1) {
  const lotes = []; let orgaosGets = 0; let chamadas = 0;
  const helpers = { httpRequest: async (o) => {
    chamadas++;
    if (o.url.includes('/contratacoes/publicacao')) {
      const tem = o.qs.codigoModalidadeContratacao === 8 && o.qs.dataInicial === '20260101';
      return { statusCode: tem ? 200 : 204, body: tem ? { data: [{ orgaoEntidade: { cnpj: '1', esferaId: 'M' }, anoCompra: 2026, sequencialCompra: o.qs.pagina }], totalPaginas: 2 } : null };
    }
    if (o.url.endsWith('/itens')) return { statusCode: 200, body: [{ numeroItem: 1, temResultado: true }] };
    if (o.url.endsWith('/resultados')) return { statusCode: 200, body: [{ tipoPessoa: 'PF', niFornecedor: '123', nomeRazaoSocialFornecedor: 'X', valorTotalHomologado: 1 }] };
    if (o.url.endsWith('/orgaos')) { orgaosGets++; return { statusCode: 200, body: { orgaos: [{ cnpj: 'A' }, { cnpj: 'B' }], meses: [{ inicio: '20260101', fim: '20260131' }, { inicio: '20260201', fim: '20260228' }] } }; }
    if (o.url.endsWith('/contratos')) return { statusCode: 200, body: { data: [{ tipoPessoa: 'PF', niFornecedor: '1', nomeRazaoSocialFornecedor: 'Y', valorGlobal: 1 }], totalPaginas: 1 } };
    if (o.url.endsWith('/lote')) { if (lotes.length === falharEm) return { statusCode: 409, body: { erro: 'cancelada' } }; lotes.push(o.body); return { statusCode: 200, body: { ok: true } }; }
    throw new Error('url inesperada ' + o.url);
  } };
  const payload = { coleta_id: 1, execucao_id: 9, codigo_ibge: '4115804', ano: 2026, cursor,
    meses: [{ inicio: '20260101', fim: '20260131' }, { inicio: '20260201', fim: '20260228' }], modalidades: [6, 8], pausa_ms: 0,
    callbacks: { lote: 'http://l/lote', orgaos: 'http://l/orgaos', concluida: 'http://l/c', erro: 'http://l/e' } };
  const $ = () => ({ first: () => ({ json: { headers: { 'x-webhook-secret': 's' } } }) });
  return (async () => {
    let out = (await prep.call({}, { first: () => ({ json: { body: payload } }) }, $))[0].json;
    let voltas = 0;
    while (!out.fim && voltas++ < 100) out = (await passo.call({ helpers }, { first: () => ({ json: out }) }, $))[0].json;
    return { lotes, orgaosGets, out, voltas };
  })();
}

const ok = (c, m) => { console.log((c ? 'ok    ' : 'FALHA ') + m); if (!c) process.exitCode = 1; };
let r = await rodar(null);
const tipos = r.lotes.map((l) => l.tipo + ':' + (l.cursor.mes_idx) + '/' + (l.cursor.modalidade_idx ?? l.cursor.orgao_idx) + 'p' + l.cursor.pagina);
ok(r.lotes.filter((l) => l.tipo === 'contratacoes').length === 5, 'contratações: 2 meses × 2 modalidades + página 2 = 5 lotes · ' + tipos.join(' '));
ok(r.lotes.filter((l) => l.tipo === 'contratos').length === 4 && r.orgaosGets === 1, 'contratos: 2 órgãos × 2 meses = 4 lotes, 1 GET de órgãos');
ok(r.out.fim && r.out.estado.lotes === 9, 'termina com fim=true e 9 lotes');
const txt = JSON.stringify(r.lotes);
ok(!txt.includes('"123"') && !txt.includes('"X"') && !txt.includes('"Y"'), 'PF removida dos lotes (resultados e contratos)');
// retomada no meio da página 1 da modalidade 8 do mês 0 → próximo é página 2
r = await rodar({ etapa: 'contratacoes', mes_idx: 0, modalidade_idx: 1, pagina: 1, total_paginas: 2 });
ok(r.lotes[0].cursor.pagina === 2 && r.lotes[0].cursor.modalidade_idx === 1 && r.lotes.filter((l) => l.tipo === 'contratacoes').length === 3, 'retomada em contratações continua na página seguinte');
r = await rodar({ etapa: 'contratos', orgao_idx: 0, orgao_cnpj: 'B', mes_idx: 0, pagina: 1, total_paginas: 1 });
ok(r.lotes.length === 1 && r.lotes[0].cursor.orgao_cnpj === 'B' && r.lotes[0].cursor.mes_idx === 1, 'retomada em contratos localiza o órgão pelo CNPJ e segue no mês seguinte');
let erro = null; try { await rodar(null, 2); } catch (e) { erro = e.message; }
ok(erro && erro.includes('409'), '409 do Laravel interrompe sem tentar de novo · ' + erro);
