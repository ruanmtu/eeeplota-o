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
  const grupoCab = agrupaPorLinha(marcas).filter(l => l.itens.length >= 4 && l.itens.length % 4 === 0)
    .sort((a, b) => b.itens.length - a.itens.length || b.y - a.y)[0];
  if (!grupoCab) throw new Error('Não encontrei o cabeçalho S/T das séries e semestres. Confira se o PDF é do modelo da matriz.');
  const cab = grupoCab.itens.map(i => ({ ...i, cx: i.x + (i.w || 0) / 2 })).sort((a, b) => a.cx - b.cx);
  const N = cab.length;   // 4 colunas por série (S e T de cada semestre): 4 = 1 série, 8 = 2 séries, 12 = 3 séries
  if (N % 4 !== 0 || N < 4) throw new Error('O cabeçalho S/T não tem um número de colunas válido (4, 8 ou 12).');
  const colunas = cab.map((c, i) => ({ cx: c.cx, serie: Math.floor(i / 4) + 1, semestre: (Math.floor(i / 2) % 2) + 1, tipo: i % 2 === 0 ? 'S' : 'T' }));
  const yCab = grupoCab.y;
  const cxMin = colunas[0].cx, cxMax = colunas[N - 1].cx;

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
    const valores = Array(N).fill(null);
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
    for (let k = 0; k < N; k++) {
      const soma = doBloco.reduce((s, c) => s + (c.valores[k] || 0), 0);
      if (soma !== (sub.valores[k] || 0)) divergencias.push(`${b}: ${colunas[k].serie}ª série, ${colunas[k].semestre}º sem, ${colunas[k].tipo === 'S' ? 'aulas/sem' : 'h/a'}: somou ${soma}, o PDF diz ${sub.valores[k] || 0}`);
    }
  }
  if (geral) {
    for (let k = 0; k < N; k++) {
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
    series: N / 4,
    componentes: componentes.map(c => ({ ...c, valores: c.valores.map(v => v ?? 0), total: c.total })),
    subtotais,
    geral,
    divergencias,
    avisos,
  };
}

/** Lê todas as páginas do PDF e devolve, para cada página, a lista de itens de texto */
export async function lerPaginasDoPdf(pdfjs, dados) {
  const doc = await pdfjs.getDocument({ data: dados, isEvalSupported: false }).promise;
  const paginas = [];
  for (let n = 1; n <= doc.numPages; n++) {
    const tc = await (await doc.getPage(n)).getTextContent();
    paginas.push({ pagina: n, itens: tc.items.map(it => {
      const [a, b, , , e, f] = it.transform;
      return { str: it.str, x: e, y: f, w: it.width, girado: Math.abs(b) > 0.01 };   // texto vertical (rótulos laterais)
    }) });
  }
  return paginas;
}

/** Lê o PDF (uma ou mais matrizes, uma por página). Páginas que não são matriz ficam de fora, com o motivo. */
export function interpretarDocumento(paginas) {
  const matrizes = [];
  const ignoradas = [];
  for (const { pagina, itens } of paginas) {
    try {
      const r = interpretarItens(itens);
      if (!r.curso) { ignoradas.push({ pagina, motivo: 'Nome do curso não encontrado' }); continue; }
      matrizes.push({ ...r, pagina });
    } catch (erro) {
      ignoradas.push({ pagina, motivo: erro.message });
    }
  }
  return { cursos: montarCursos(matrizes), matrizes: matrizes.length, ignoradas };
}

const chaveCurso = nome => nome.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().replace(/\s+/g, ' ').trim();

/**
 * Junta as matrizes de um mesmo curso. Cada série vem da primeira matriz que a traz:
 * um curso com matriz de 1ª e 2ª séries e outra de 3 séries usa a 3ª do documento de 3 séries.
 */
export function montarCursos(matrizes) {
  const grupos = new Map();
  for (const m of matrizes) {
    const k = chaveCurso(m.curso);
    if (!grupos.has(k)) grupos.set(k, { nome: m.curso, matrizes: [] });
    grupos.get(k).matrizes.push(m);
  }
  const cursos = [];
  for (const g of grupos.values()) {
    const series = [];
    const maxSerie = Math.max(...g.matrizes.map(m => m.series));
    for (let s = 1; s <= maxSerie; s++) {
      const origem = g.matrizes.find(m => m.series >= s);
      if (!origem) continue;
      const componentes = origem.componentes
        .map(c => {
          const a1 = c.valores[(s - 1) * 4] || 0, a2 = c.valores[(s - 1) * 4 + 2] || 0;
          return { nome: c.nome, tipo: c.tipo, a1, a2 };
        })
        .filter(c => c.a1 || c.a2);
      series.push({
        serie: s,
        origemPagina: origem.pagina,
        componentes,
        conferido: origem.divergencias.length === 0,
        divergencias: origem.divergencias,
      });
    }
    cursos.push({ nome: g.nome, series, documentos: g.matrizes.map(m => ({ pagina: m.pagina, series: m.series })) });
  }
  return cursos;
}
