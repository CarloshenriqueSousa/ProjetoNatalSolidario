# Fluxo de branches e Pull Requests

Este fluxo mantém `main` estável e reúne o trabalho da equipe em `dev` antes
de publicar uma versão oficial.

## Para que serve cada branch

- `main`: versão oficial e estável do projeto. Evite trabalhar diretamente nela.
- `dev`: integração do trabalho revisado, antes de chegar à versão oficial.
- Branches de tarefa: trabalho isolado de cada melhoria ou correção, criadas a
  partir de `dev`.

## Criar `dev` uma vez

Uma pessoa da equipe cria e publica a branch de integração a partir da versão
atual de `main`:

```bash
git switch main
git pull origin main
git switch -c dev
git push -u origin dev
```

Se `dev` já existir no GitHub, não crie outra: cada integrante atualiza as
referências locais e passa a usá-la:

```bash
git fetch origin
git switch dev
git pull origin dev
```

## Trabalhar em uma tarefa

Crie uma branch nova para cada tarefa, sempre a partir da `dev` atualizada.
Use nomes curtos que expliquem a alteração, por exemplo `fix/validacao-roupas`
ou `feature/relatorio-financeiro`.

```bash
git switch dev
git pull origin dev
git switch -c fix/descricao-da-tarefa
```

Faça alterações pequenas e relacionadas, rode os testes aplicáveis e revise o
diff antes de publicar:

```bash
git status
git diff --check
git diff
git add caminho/do/arquivo
git commit -m "Corrige descrição da tarefa"
git push -u origin fix/descricao-da-tarefa
```

## Abrir e revisar o Pull Request

1. No GitHub, abra um Pull Request da branch da tarefa **para `dev`**.
2. Descreva o objetivo, as alterações e como foram validadas. Inclua capturas
   de tela quando a mudança afetar a interface.
3. Peça revisão de outro integrante. Não aprove o próprio PR; responda aos
   comentários e faça novos commits na mesma branch quando necessário.
4. Só integre depois das aprovações exigidas pela equipe e dos testes
   concluídos. Prefira a opção de merge usada pelo repositório, sem apagar ou
   reescrever o histórico de branches compartilhadas.
5. Depois do merge, atualize `dev` e remova a branch da tarefa quando não for
   mais necessária.

Quando `dev` estiver validada para publicação, abra outro Pull Request de
**`dev` para `main`**. A revisão desse PR é a etapa de aprovação da versão
oficial.

## Resolver conflito com a branch de destino

O conflito deve ser resolvido atualizando a branch do PR com a branch que está
como destino (base) dele. Primeiro confira o destino no GitHub e guarde ou
finalize suas alterações locais antes de trocar de branch. Em seguida:

```bash
git fetch origin
git switch nome-da-branch-do-pr
git merge origin/nome-da-branch-destino
```

Abra os arquivos marcados como conflitantes, preserve as alterações corretas
dos dois lados e remova os marcadores `<<<<<<<`, `=======` e `>>>>>>>`. Depois
rode os testes relevantes e confira o resultado:

```bash
git diff --check
git status
git add caminho/dos/arquivos-resolvidos
git commit -m "Resolve conflitos com a branch de destino"
git push
```

O push atualiza o PR aberto. Não use `git push --force` em uma branch
compartilhada para contornar conflitos.

**PR #4:** a base atual é `main`; portanto, se o PR continuar aberto com esse
destino, atualize sua branch com `origin/main`. Só use `origin/dev` se a equipe
decidir explicitamente mudar o destino do PR para `dev`.

## Boas práticas

- Um PR deve tratar de uma tarefa e ter um título objetivo.
- Não inclua senhas, `config/config.local.php` ou dados reais de usuários.
- Não faça push direto em `main` ou `dev`; use Pull Requests.
- Se a branch de destino avançar, atualize sua branch com ela e execute os
  testes novamente antes do merge.
- Apague branches de tarefa somente depois que o PR tiver sido integrado ou
  encerrado.
