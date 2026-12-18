/* Funções comuns: professores e lotações salvos neste navegador. */
export const PROFS_KEY = 'lotacao.professores';
export const LOTS_KEY = 'lotacao.salvas';

export const lerProfs = () => JSON.parse(localStorage.getItem(PROFS_KEY) || '[]');
export const gravarProfs = lista => localStorage.setItem(PROFS_KEY, JSON.stringify(lista));
export const lerLots = () => JSON.parse(localStorage.getItem(LOTS_KEY) || '[]');
export const gravarLots = lista => localStorage.setItem(LOTS_KEY, JSON.stringify(lista));

export const $ = id => document.getElementById(id);

export function el(tag, props = {}, ...filhos) {
    const n = document.createElement(tag);
    Object.assign(n, props);
    filhos.forEach(f => n.append(f));
    return n;
}

export const dataCurta = iso => new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });

/* Tabela de turmas e componentes com as aulas por semana de cada semestre */
export function tabelaItens(itens) {
    const cab = el('thead', {}, el('tr', {},
        el('th', { textContent: 'Turma' }), el('th', { textContent: 'Componente' }),
        el('th', { className: 'text-center', textContent: 'Aulas/sem · 1º' }),
        el('th', { className: 'text-center', textContent: 'Aulas/sem · 2º' })));
    const corpo = el('tbody');
    itens.forEach(i => {
        corpo.append(el('tr', {},
            el('td', { textContent: i.serie + 'ª série' }),
            el('td', { textContent: i.componente }),
            el('td', { className: 'text-center', textContent: i.a1 || '—' }),
            el('td', { className: 'text-center', textContent: i.a2 || '—' })));
    });
    const tabela = el('table', { className: 'table table-sm align-middle mb-0' }, cab, corpo);
    return el('div', { className: 'table-responsive' }, tabela);
}

/* Linha vazia para tabelas sem componentes */
export function tabelaVazia(colunas) {
    return el('tr', {}, el('td', { colSpan: colunas, className: 'lt-obs', textContent: 'Nenhum componente com aulas nesta série.' }));
}

/* Professor de cada semestre de um item salvo (lotações antigas tinham um só campo: "professor") */
export const profDoSemestre = (item, sem) => (sem === 1 ? (item.prof1 ?? item.professor) : (item.prof2 ?? item.professor)) || null;

/* Agrupa a lotação por professor: cada linha é um componente num semestre, com as aulas por semana */
export function porProfessor(lot) {
    const mapa = new Map();
    const pegar = (nome) => { if (!mapa.has(nome)) mapa.set(nome, []); return mapa.get(nome); };
    lot.itens.forEach(i => {
        [[1, i.a1], [2, i.a2]].forEach(([sem, aulas]) => {
            if (!aulas) return;
            const nome = profDoSemestre(i, sem) || 'Sem professor indicado';
            pegar(nome).push({ serie: i.serie, componente: i.componente, sem, aulas });
        });
    });
    return mapa;
}

/* Tabela: turma, componente, semestre e aulas por semana (com total por semestre no rodapé) */
export function tabelaPorSemestre(linhas) {
    const corpo = el('tbody');
    const tot = { 1: 0, 2: 0 };
    linhas.sort((a, b) => a.serie - b.serie || a.sem - b.sem || a.componente.localeCompare(b.componente, 'pt-BR'));
    linhas.forEach(l => {
        tot[l.sem] += l.aulas;
        corpo.append(el('tr', {},
            el('td', { textContent: l.serie + 'ª série' }),
            el('td', { textContent: l.componente }),
            el('td', { className: 'text-center', textContent: l.sem + 'º' }),
            el('td', { className: 'text-center fw-bold', textContent: l.aulas })));
    });
    const rod = el('tfoot', {}, el('tr', { className: 'lt-total' },
        el('th', { colSpan: 3, textContent: 'Total por semana · 1º: ' + tot[1] + ' · 2º: ' + tot[2] }),
        el('th', {})));
    const cabeca = el('thead', {}, el('tr', {},
        el('th', { textContent: 'Turma' }), el('th', { textContent: 'Componente' }),
        el('th', { className: 'text-center', textContent: 'Semestre' }),
        el('th', { className: 'text-center', textContent: 'Aulas/sem' })));
    return el('div', { className: 'table-responsive' }, el('table', { className: 'table table-sm align-middle mb-0' }, cabeca, corpo, rod));
}

/* Imprime só este cartão (um professor), com o botão "Imprimir" da própria lotação */
export function botaoImprimirCartao(cartao) {
    const b = el('button', { type: 'button', className: 'btn btn-outline-success btn-sm no-print btn-imprimir', textContent: 'Imprimir' });
    b.addEventListener('click', () => {
        cartao.classList.add('alvo-impressao');
        document.body.classList.add('imprimindo-um');
        window.addEventListener('afterprint', () => {
            cartao.classList.remove('alvo-impressao');
            document.body.classList.remove('imprimindo-um');
        }, { once: true });
        window.print();
        cartao.classList.remove('alvo-impressao');
        document.body.classList.remove('imprimindo-um');
    });
    return b;
}

/* Coloca o botão "Imprimir" em cada cartão marcado como imprimível */
export function ativarImpressao(raiz = document) {
    raiz.querySelectorAll('.cartao-imprimivel').forEach(c => {
        if (c.querySelector('.btn-imprimir')) return;
        const cab = c.querySelector(':scope > .lt-prof-cab') || c;
        const b = botaoImprimirCartao(c);
        b.classList.add('btn-imprimir');
        cab.append(b);
    });
}
