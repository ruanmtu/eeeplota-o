/* Lotação por PDF · interpreta a matriz curricular (modelo da SEDUC/Ceará, colunas S e T por semestre e série).
 *
 * Função pura: recebe os itens de texto do PDF (posição x, y, largura e se o texto está girado)
 * e devolve as disciplinas com aulas por semana (S) e horas-aula (T), por série e semestre.
 * Confere cada coluna contra a linha SUBTOTAL impressa no próprio PDF.
 */

const TOL_LINHA = 3;          // pontos: itens na mesma linha de texto
const TOL_COLUNA = 12;        // pontos: distância máxima entre o centro de um número e o centro do cabeçalho
const NOME_MAX_X_MARGEM = 15; // pontos: a coluna de nomes termina antes da primeira coluna S

const ehNumero = s => /^\d{1,3}(\.\d{3})+$|^\d+$/.test(s);
const paraNumero = s => parseInt(s.replace(/\./g, ''), 10);
const arrumaNome = s => s.replace(/\s+/g, ' ').replace(/:(?=\S)/g, ': ').trim();

/** Agrupa itens em linhas (mesmo y, com tolerância), da parte de cima para baixo */
function agrupaPorLinha(itens) {
  const ord = [...itens].sort((a, b) => b.y - a.y || a.x - b.x);
  const linhas = [];
  for (const it of ord) {
    const ult = linhas[linhas.length - 1];
    if (ult && Math.abs(ult.y - it.y) <= TOL_LINHA) ult.itens.push(it);
    else linhas.push({ y: it.y, itens: [it] });
  }
  return linhas;
}

/**
 * @param {Array<{str:string,x:number,y:number,w:number,girado:boolean}>} itens  itens de texto da página 1
 * @returns {object} { curso, colunas, blocos, componentes, subtotais, geral, divergencias }
 */
export function interpretarItens(itens) {
  const planos = itens
    .map(i => ({ ...i, str: (i.str || '').trim() }))
    .filter(i => i.str !== '' && !i.girado);

  /* 1) cabeçalho: a linha com 12 marcas S e T (6 pares: 1ª 1º sem, 1ª 2º sem, 2ª 1º sem, ...) */
  const marcas = planos.filter(i => i.str === 'S' || i.str === 'T');
  const grupoCab = agrupaPorLinha(marcas).filter(l => l.itens.length >= 12)
    .sort((a, b) => b.itens.length - a.itens.length || b.y - a.y)[0];
  if (!grupoCab) throw new Error('Não encontrei o cabeçalho S/T das séries e semestres. Confira se o PDF é do modelo da matriz.');
  const cab = grupoCab.itens.map(i => ({ ...i, cx: i.x + (i.w || 0) / 2 })).sort((a, b) => a.cx - b.cx).slice(0, 12);
  if (cab.length !== 12) throw new Error('O cabeçalho deveria ter 12 colunas (S e T de 2 semestres em 3 séries).');
  const colunas = cab.map(c => ({ cx: c.cx, serie: Math.floor(cab.indexOf(c) / 4) + 1, semestre: (Math.floor(cab.indexOf(c) / 2) % 2) + 1, tipo: cab.indexOf(c) % 2 === 0 ? 'S' : 'T' }));
  const yCab = grupoCab.y;
  const cxMin = colunas[0].cx, cxMax = colunas[11].cx;

  /* 2) linhas de dados: abaixo do cabeçalho */
  const abaixo = planos.filter(i => i.y < yCab - TOL_LINHA);
  const linhas = agrupaPorLinha(abaixo);

  const textoDaLinha = arr => arr.map(i => i.str).join(' ');
  const blocos = ['base_comum', 'tecnica', 'diversificada'];
  let bloco = 0;
  const componentes = [];
  const subtotais = [];
  let geral = null;
  const avisos = [];

  for (const l of linhas) {
    const nomeItens = l.itens.filter(i => !ehNumero(i.str) && i.x + (i.w || 0) / 2 < cxMin - NOME_MAX_X_MARGEM);
    const nome = arrumaNome(nomeItens.sort((a, b) => a.x - b.x).map(i => i.str).join(' '));
    const numeros = l.itens.filter(i => ehNumero(i.str));
    if (!nome && numeros.length === 0) continue;

    // valores por coluna (0..11) e total (quando existir)
    const valores = Array(12).fill(null);
    let total = null;
    for (const n of numeros) {
      const cx = n.x + (n.w || 0) / 2;
      if (cx > cxMax + TOL_COLUNA) { total = paraNumero(n.str); continue; }
      let melhor = -1, dist = Infinity;
      colunas.forEach((c, k) => { const d = Math.abs(c.cx - cx); if (d < dist) { dist = d; melhor = k; } });
      if (dist > TOL_COLUNA) { avisos.push(`Número "${n.str}" fora das colunas (${textoDaLinha(l.itens)})`); continue; }
      valores[melhor] = paraNumero(n.str);
    }

    if (/SUBTOTAL/i.test(nome)) {
      subtotais.push({ bloco: blocos[bloco], valores });
      bloco = Math.min(bloco + 1, blocos.length - 1);
      continue;
    }
    if (/TOTAL GERAL/i.test(nome) || (!nome && bloco === blocos.length - 1 && numeros.length)) {
      geral = { valores, total };
      continue;
    }
    if (!nome || valores.every(v => v === null)) continue;   // título de seção, rodapé ou texto solto
    componentes.push({ nome, tipo: blocos[bloco], valores, total });
  }

  /* 3) conferência: soma de cada coluna contra o subtotal impresso */
  const divergencias = [];
  for (const b of blocos) {
    const sub = subtotais.find(s => s.bloco === b);
    if (!sub) { divergencias.push(`Subtotal de ${b} não encontrado`); continue; }
    const doBloco = componentes.filter(c => c.tipo === b);
    for (let k = 0; k < 12; k++) {
      const soma = doBloco.reduce((s, c) => s + (c.valores[k] || 0), 0);
      if (soma !== (sub.valores[k] || 0)) divergencias.push(`${b}: ${colunas[k].serie}ª série, ${colunas[k].semestre}º sem, ${colunas[k].tipo === 'S' ? 'aulas/sem' : 'h/a'}: somou ${soma}, o PDF diz ${sub.valores[k] || 0}`);
    }
  }
  if (geral) {
    for (let k = 0; k < 12; k++) {
      const soma = componentes.reduce((s, c) => s + (c.valores[k] || 0), 0);
      if (soma !== (geral.valores[k] || 0)) divergencias.push(`Total geral, coluna ${k + 1}: somou ${soma}, o PDF diz ${geral.valores[k] || 0}`);
    }
  }

  /* 4) curso: linha do título, ex.: "CURSO TÉCNICO DE NÍVEL MÉDIO EM ..." */
  const titulo = planos.find(i => i.str.toUpperCase() === 'CURSO' && planos.some(j => /TÉCNICO|TECNICO/i.test(j.str) && Math.abs(j.y - i.y) <= TOL_LINHA));
  const curso = titulo ? arrumaNome(planos.filter(i => Math.abs(i.y - titulo.y) <= TOL_LINHA && i.x >= titulo.x - 1)
    .sort((a, b) => a.x - b.x).map(i => i.str).join(' ')) : '';

  return {
    curso,
    colunas,
    componentes: componentes.map(c => ({ ...c, valores: c.valores.map(v => v ?? 0), total: c.total })),
    subtotais,
    geral,
    divergencias,
    avisos,
  };
}

/** Monta o JSON final para a série e semestres escolhidos (ex.: serie=1, semestres=[1,2]) */
export function montarLotacao(resultado, { serie, semestres, fonte }) {
  const idxs = [];                                   // índices das colunas S/T da série e semestres pedidos
  resultado.colunas.forEach((c, k) => { if (c.serie === serie && semestres.includes(c.semestre)) idxs.push(k); });
  const pares = [...new Set(idxs.map(k => Math.floor(k / 2)))];   // pares (S,T) de cada semestre
  const disciplinas = [];
  for (const c of resultado.componentes) {
    const sems = pares.map(p => {
      const S = c.valores[p * 2], T = c.valores[p * 2 + 1];
      const sem = resultado.colunas[p * 2].semestre;
      return S || T ? { semestre: sem, aulas_semana: S, horas_aula: T } : null;
    }).filter(Boolean);
    if (sems.length === 0) continue;
    disciplinas.push({
      nome: c.nome,
      tipo: c.tipo,
      semestres: sems.sort((a, b) => a.semestre - b.semestre),
      horas_aula_total: sems.reduce((s, x) => s + x.horas_aula, 0),
    });
  }
  const porSemestre = semestres.slice().sort().map(sem => {
    const sel = disciplinas.flatMap(d => d.semestres.filter(x => x.semestre === sem));
    return { semestre: sem, aulas_semana: sel.reduce((s, x) => s + x.aulas_semana, 0), horas_aula: sel.reduce((s, x) => s + x.horas_aula, 0) };
  });
  return {
    curso: resultado.curso,
    fonte_pdf: fonte,
    serie,
    semestres: semestres.slice().sort(),
    conferencia: resultado.divergencias.length ? { ok: false, divergencias: resultado.divergencias } : { ok: true, divergencias: [] },
    totais: { por_semestre: porSemestre, horas_aula_total: porSemestre.reduce((s, x) => s + x.horas_aula, 0) },
    disciplinas,
  };
}

/** Lê o PDF no navegador (pdf.js) e devolve os itens de texto da página 1 */
export async function lerItensDoPdf(pdfjs, dados) {
  const doc = await pdfjs.getDocument({ data: dados, isEvalSupported: false }).promise;
  const pagina = await doc.getPage(1);
  const tc = await pagina.getTextContent();
  return tc.items.map(it => {
    const [a, b, , , e, f] = it.transform;
    return { str: it.str, x: e, y: f, w: it.width, girado: Math.abs(b) > 0.01 };   // texto vertical (rótulos laterais)
  });
}
