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

console.log(`\n${falhas === 0 ? `TUDO OK (${oks} verificações, workflows n8n)` : `${falhas} FALHA(S) de ${falhas + oks}`}`);
process.exit(falhas ? 1 : 0);
