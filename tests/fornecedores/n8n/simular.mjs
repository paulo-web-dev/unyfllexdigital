// Simula os Code nodes dos workflows n8n do módulo Fornecedores com APIs FALSAS (sem rede).
// Lê o código direto dos JSON versionados em docs/fornecedores/n8n — testa o que vai ser importado.
// Uso: node tests/fornecedores/n8n/simular.mjs   (o rodar.php chama sozinho se houver node)
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = join(dirname(fileURLToPath(import.meta.url)), '..', '..', '..');
const AsyncFn = Object.getPrototypeOf(async function () {}).constructor;
const timeoutReal = globalThis.setTimeout;
globalThis.setTimeout = (fn) => timeoutReal(fn, 0); // sem espera real nos backoffs

let falhas = 0;
let oks = 0;
const ok = (c, m) => { console.log((c ? '  ok   ' : '  FALHA ') + m); c ? oks++ : falhas++; };

function codigo(arquivo, no) {
  const wf = JSON.parse(readFileSync(join(raiz, 'docs', 'fornecedores', 'n8n', arquivo), 'utf8'));
  const n = wf.nodes.find((x) => x.name === no);
  if (!n) throw new Error(`Nó "${no}" não encontrado em ${arquivo}`);
  const nomes = new Set(wf.nodes.map((x) => x.name));
  for (const [origem, c] of Object.entries(wf.connections)) {
    if (!nomes.has(origem)) throw new Error(`${arquivo}: conexão de nó inexistente "${origem}"`);
    c.main.flat().forEach((d) => { if (!nomes.has(d.node)) throw new Error(`${arquivo}: conexão para nó inexistente "${d.node}"`); });
  }
  return n.parameters.jsCode;
}

async function rodar(code, helpers, entrada, ref) {
  return new AsyncFn('$input', '$', code).call({ helpers }, { first: () => ({ json: entrada }) }, ref);
}

// ------------------------------------------------------------------ busca-pncp
console.log('== Workflow busca-pncp');
{
  let chamadas = 0;
  let falhasProgramadas = 1;
  const helpers = {
    async httpRequest(o) {
      chamadas++;
      if (o.url.includes('/contratacoes/publicacao')) {
        const m = o.qs.codigoModalidadeContratacao; const p = o.qs.pagina;
        if (!/^\d{8}$/.test(o.qs.dataInicial)) throw new Error('data fora do formato AAAAMMDD');
        if (m === 6 && p === 1 && falhasProgramadas-- > 0) return { statusCode: 503, body: 'instável' };
        if (m === 8) return { statusCode: 204, body: '' };
        return { statusCode: 200, body: { data: [{ numeroControlePNCP: `X-${m}-${p}`, orgaoEntidade: { cnpj: '76417005000186' }, anoCompra: 2026, sequencialCompra: p }], totalPaginas: m === 6 ? 2 : 1, numeroPagina: p } };
      }
      if (o.url.endsWith('/itens')) return { statusCode: 200, body: [{ numeroItem: 1, temResultado: true }, { numeroItem: 2, temResultado: false }] };
      if (o.url.endsWith('/resultados')) return { statusCode: 200, body: [{ niFornecedor: '00000000000191', tipoPessoa: 'PJ' }] };
      return { statusCode: 404, body: null };
    },
  };
  const preparar = codigo('busca-pncp.json', 'Preparar estado');
  const buscar = codigo('busca-pncp.json', 'Buscar página PNCP');
  const proximo = codigo('busca-pncp.json', 'Próximo');
  let out = (await rodar(preparar, helpers, { body: {
    busca_id: 1, execucao_id: 9, filtros: { uf: 'PR', codigo_ibge: '4106902', data_inicial: '20261101', data_final: '20261127' },
    modalidades: [4, 6, 8], progresso: { 4: { pagina: 1, total: 1, ok: true } }, tamanho_pagina: 20, callbacks: { lote: 'L', concluida: 'C', erro: 'E' },
  } }))[0].json;
  ok(out.estado.modalidades[out.estado.cursor.i] === 6 && out.estado.cursor.pagina === 1, 'retomada pula a modalidade já concluída (4)');
  const lotes = [];
  while (!out.fim && lotes.length < 10) {
    const r = (await rodar(buscar, helpers, out))[0].json;
    lotes.push(`${r.lote.modalidade}:${r.lote.pagina}/${r.lote.total_paginas}`);
    out = (await rodar(proximo, helpers, {}, () => ({ item: { json: r } })))[0].json;
  }
  ok(JSON.stringify(lotes) === JSON.stringify(['6:1/2', '6:2/2', '8:1/0']), `lotes na ordem certa (${lotes.join(', ')}), 204 = sem resultado`);
  ok(chamadas === 8, `retry após 503 e itens/resultados só quando há resultado (${chamadas} chamadas)`);
}

// ------------------------------------------------------------------ enriquecimento-cnpj
console.log('== Workflow enriquecimento-cnpj');
{
  const tentativas = {};
  const helpers = {
    async httpRequest(o) {
      const cnpj = o.url.split('/').pop();
      tentativas[cnpj] = (tentativas[cnpj] || 0) + 1;
      if (cnpj === '1') return { statusCode: 200, body: { razao_social: 'A', qsa: [{ nome_socio: 'PESSOA' }], descricao_situacao_cadastral: 'ATIVA' } };
      if (cnpj === '2') return { statusCode: 404, body: { message: 'not found' } };
      if (cnpj === '3') return tentativas[cnpj] < 3 ? { statusCode: 429, body: '' } : { statusCode: 200, body: { company: { name: 'C', members: [{ person: 'X' }] } } };
      return { statusCode: 500, body: 'erro' };
    },
  };
  const consultar = codigo('enriquecimento-cnpj.json', 'Consultar provedor');
  const fila = { execucao_id: 7, provedor: 'brasilapi', url_modelo: 'https://x/{cnpj}', intervalo_ms: 10, lote_envio: 3, callback_resultado: 'CB', cnpjs: ['1', '2', '3', '4'] };
  const out = await rodar(consultar, helpers, fila);
  const r = Object.fromEntries(out.flatMap((o) => o.json.corpo.resultados).map((x) => [x.cnpj, x]));
  ok(out.length === 2 && out[0].json.corpo.final === false && out[1].json.corpo.final === true, 'lotes de envio com final:true no último');
  ok(r['1'].ok && !('qsa' in r['1'].dados), '200: QSA removido antes de sair do n8n');
  ok(!r['2'].ok && r['2'].status_http === 404 && tentativas['2'] === 1, '404: não encontrado, sem nova tentativa');
  ok(r['3'].ok && tentativas['3'] === 3 && !('members' in r['3'].dados.company), '429: backoff e sucesso na 3ª; members removido');
  ok(!r['4'].ok && tentativas['4'] === 4, '500 persistente: erro após 4 tentativas');
  ok((await rodar(consultar, helpers, { execucao_id: null, cnpjs: [] })).length === 0, 'fila vazia: nada sai');
}

// ------------------------------------------------------------------ atas-pncp
console.log('== Workflow atas-pncp');
{
  const chamadas = {};
  const helpers = {
    async httpRequest(o) {
      chamadas[o.url] = (chamadas[o.url] || 0) + 1;
      if (o.url === 'A1') return { statusCode: 200, body: [{ sequencialDocumento: 1, titulo: 'Ata da sessão', url: 'https://pncp.gov.br/x/1', statusAtivo: true, tipoDocumentoId: 16, extra: 'descartar', cnpj: '1' }] };
      if (o.url === 'A2') return { statusCode: 404, body: null };
      if (o.url === 'A3') return chamadas[o.url] < 2 ? { statusCode: 503, body: '' } : { statusCode: 200, body: [] };
      if (o.url === 'A4') return { statusCode: 400, body: 'ruim' };
      return { statusCode: 500, body: '' };
    },
  };
  const arq = 'atas-pncp.json';
  const cfg = (await rodar(codigo(arq, 'Configuração'), helpers, { body: { origem: 'manual', limite: 999 } }))[0].json;
  ok(cfg.pendentes_url.endsWith('/api/n8n/fornecedores/atas/pendentes?limite=50') && cfg.origem === 'manual', 'configuração: limite do webhook limitado a 50');

  const fila = {
    execucao_id: 5, total: 4,
    callbacks: { arquivos: 'CB-ARQ', documento: 'CB-DOC', final: 'CB-FIM' },
    contratacoes: [{ contratacao_id: 1, url_arquivos: 'A1' }, { contratacao_id: 2, url_arquivos: 'A2' }, { contratacao_id: 3, url_arquivos: 'A3' }, { contratacao_id: 4, url_arquivos: 'A4' }],
  };
  const out = await rodar(codigo(arq, 'Listar anexos no PNCP'), helpers, fila);
  const por = Object.fromEntries(out.map((o) => [o.json.corpo.contratacao_id, o.json]));
  ok(out.length === 4 && out.every((o) => o.json.callback === 'CB-ARQ' && o.json.corpo.execucao_id === 5), 'um item por contratação, para o callback atas/arquivos');
  ok(por[1].corpo.ok && por[1].corpo.arquivos.length === 1 && !('extra' in por[1].corpo.arquivos[0]) && por[1].corpo.arquivos[0].titulo === 'Ata da sessão', '200: só os campos usados seguem para o Laravel');
  ok(!por[2].corpo.ok && por[2].corpo.status_http === 404 && chamadas.A2 === 1, '404: sem anexos, sem nova tentativa');
  ok(por[3].corpo.ok && chamadas.A3 === 2, '503: backoff e sucesso na 2ª');
  ok(!por[4].corpo.ok && por[4].corpo.status_http === 400 && chamadas.A4 === 1, '400: erro sem insistir');
  ok((await rodar(codigo(arq, 'Listar anexos no PNCP'), helpers, { execucao_id: null, contratacoes: [] })).length === 0, 'fila vazia: nada sai');

  const ref = (no) => ({ first: () => ({ json: no === 'Pedir pendentes' ? fila : {} }) });
  const todos = (itens) => ({ first: () => ({ json: itens[0] }), all: () => itens.map((json) => ({ json })) });
  const rodarTodos = (code, itens) => new AsyncFn('$input', '$', code).call({ helpers }, todos(itens), ref);
  const sep = await rodarTodos(codigo(arq, 'Separar documentos'), [{ ok: true, documentos: [{ documento_id: 7 }, { documento_id: 8 }] }, { ok: true, documentos: [{ documento_id: 7 }] }, { ok: false, erro: 'x' }]);
  ok(sep.length === 2 && sep[0].json.callback === 'CB-DOC' && sep[0].json.corpo.documento_id === 7 && sep[1].json.corpo.execucao_id === 5 && sep.every((s) => s.json.pular === false), 'separar: um item por documento, sem repetir');
  const vazio = await rodarTodos(codigo(arq, 'Separar documentos'), [{ ok: true, documentos: [] }]);
  ok(vazio.length === 1 && vazio[0].json.pular === true, 'nenhum documento: item marcador para ainda fechar a rodada');
  const fim = await rodarTodos(codigo(arq, 'Fechar rodada'), [{ ok: true }, { error: 'timeout' }]);
  ok(fim.length === 1 && fim[0].json.callback === 'CB-FIM' && fim[0].json.corpo.execucao_id === 5 && fim[0].json.falhas === 1, 'fechar rodada: um callback final, mesmo com documento que falhou');
  const erro = await rodarTodos(codigo(arq, 'Montar erro da rodada'), [{ error: { message: 'Code node quebrou' } }]);
  ok(erro[0].json.callback === 'CB-FIM' && erro[0].json.corpo.erro_rodada === 'Code node quebrou', 'erro na rodada: final com erro_rodada');
}

// ------------------------------------------------------------------ busca-pncp: endpoint (Fase 3B)
console.log('== Workflow busca-pncp · endpoint');
{
  const urls = [];
  const helpers = { async httpRequest(o) { urls.push(o.url); return o.url.includes('/contratacoes/') ? { statusCode: 200, body: { data: [], totalPaginas: 0 } } : { statusCode: 404, body: null }; } };
  const preparar = codigo('busca-pncp.json', 'Preparar estado');
  const buscar = codigo('busca-pncp.json', 'Buscar página PNCP');
  const corpo = (endpoint) => ({ body: { busca_id: 1, execucao_id: 2, endpoint, filtros: { uf: 'PR', data_inicial: '20261128', data_final: '20261129' }, modalidades: [6], progresso: {}, callbacks: { lote: 'L', concluida: 'C', erro: 'E' } } });
  for (const [ep, esperado] of [['atualizacao', '/contratacoes/atualizacao'], [undefined, '/contratacoes/publicacao'], ['../../x', '/contratacoes/publicacao']]) {
    urls.length = 0;
    const est = (await rodar(preparar, helpers, corpo(ep)))[0].json;
    await rodar(buscar, helpers, est);
    ok(urls[0] && urls[0].endsWith(esperado), `endpoint ${JSON.stringify(ep)} → ${esperado}`);
  }
}

// ------------------------------------------------------------------ buscas-recorrentes
console.log('== Workflow buscas-recorrentes');
{
  const out = await rodar(codigo('buscas-recorrentes.json', 'Configuração'), {}, {});
  ok(out[0].json.url.endsWith('/api/n8n/fornecedores/recorrentes/rodar'), 'chama a rodada no Laravel');
  const wf = JSON.parse(readFileSync(join(raiz, 'docs', 'fornecedores', 'n8n', 'buscas-recorrentes.json'), 'utf8'));
  ok(wf.nodes.find((n) => n.type.endsWith('scheduleTrigger')).parameters.rule.interval[0].expression === '0 6 * * *' && wf.settings.timezone === 'America/Sao_Paulo', 'todo dia às 6h, fuso de Brasília');
}

console.log(`\n${falhas === 0 ? `TUDO OK (${oks} verificações, workflows n8n)` : `${falhas} FALHA(S) de ${falhas + oks}`}`);
process.exit(falhas ? 1 : 0);
