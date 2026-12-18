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
