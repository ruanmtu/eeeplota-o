# Sistema de lotação dos professores

Login com os usuários do sistema da escola (diretor e coordenação). Depois do login:

- **Gerar lotação:** lê a matriz curricular em PDF no navegador (o arquivo não é enviado) e mostra as aulas por semana de cada componente, por série e semestre. O gestor escolhe o professor de cada componente, entre os professores do cadastro da escola, e salva a lotação.
- **Professores:** lista os professores ativos do cadastro da escola, com as lotações em que cada um aparece.
- **Lotações geradas:** lista as lotações salvas, com a visualização por professor.

## Arquivos

- `index.php`: página inicial (saudação e atalhos). `login.php` e `logout.php`: entrada e saída.
- `gerar.php` + `assets/js/gerar.js`: geração da lotação. `assets/js/lotacao_pdf.js`: leitura do PDF.
- `professores.php` e `professor.php`: cadastro e lotação individual.
- `lotacoes.php` e `lotacao.php`: lotações salvas.
- `api/salvar.php`: grava a lotação.
- `banco_lotacao.sql`: tabelas do banco da lotação.
- `includes/`: núcleo (sessão, bancos, layout). Pasta bloqueada no navegador.

## Configuração no servidor (não vai para o repositório)

Crie o arquivo **`lotacao_config.php` fora de `public_html`**, na pasta home da conta (ao lado de `domains/`):

```php
<?php
return [
    'exibir_erros' => false,
    // Banco da lotação: leitura e gravação
    'lot' => [
        'host' => '127.0.0.1',
        'nome' => 'u128975241_lotacao',
        'usuario' => 'u128975241_lotacao',
        'senha' => 'SENHA_DO_BANCO_DA_LOTACAO',
    ],
    // Cadastro da escola: somente leitura (usuário criado só para consulta)
    'esc' => [
        'host' => '127.0.0.1',
        'nome' => 'NOME_DO_BANCO_DA_ESCOLA',
        'usuario' => 'USUARIO_SOMENTE_LEITURA',
        'senha' => 'SENHA_SOMENTE_LEITURA',
    ],
];
```

Depois, importe `banco_lotacao.sql` no banco da lotação (phpMyAdmin).

## Publicação

Actions › Publicar na Hostinger › Run workflow. O conteúdo de `public_html` é substituído pelo repositório; o `lotacao_config.php` fica fora dele e não é apagado.
