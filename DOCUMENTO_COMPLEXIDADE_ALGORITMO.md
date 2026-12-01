# Documento de Complexidade Algoritmica - Gestao RVHotel

## 1. Objectivo

Este documento explica a complexidade dos principais algoritmos utilizados no ficheiro `gestao.php`, que implementa o painel administrativo do RVHotel.

As notacoes `n`, `n_h`, `n_q`, `n_r`, `n_p`, `n_s` e `n_rs` representam, respectivamente:

- `n_h`: numero de hospedes;
- `n_q`: numero de quartos;
- `n_r`: numero de reservas;
- `n_p`: numero de pagamentos;
- `n_s`: numero de servicos;
- `n_rs`: numero de relacoes entre reservas e servicos;
- `n`: quantidade geral de registos afectados por uma operacao.

Na complexidade de consultas SQL, nao se considera apenas o processamento feito em PHP. O tempo real depende do motor da base de dados, dos indices existentes e do plano de execucao escolhido.

## 2. Estrutura geral do algoritmo

O processamento de cada pedido segue estes passos:

1. Validar a autenticacao e o estado do utilizador.
2. Abrir a ligacao a base de dados.
3. Criar ou recuperar o token CSRF.
4. Determinar a aba activa.
5. Quando o pedido usa `POST`, validar os dados e executar uma operacao.
6. Quando o pedido usa `GET`, carregar os dados necessarios.
7. Percorrer as colecoes em PHP para construir as tabelas e formularios HTML.

### Complexidade do processamento inicial

O token CSRF usa 32 bytes aleatorios:

- Tempo: `O(1)`;
- Espaco: `O(1)`.

A verificacao da aba usa `array_key_exists` sobre uma lista fixa de seis elementos:

- Tempo: `O(1)`;
- Espaco: `O(1)`.

## 3. Validacao dos dados

As funcoes `form_text`, `form_id`, `form_integer`, `form_money`, `form_date`, `form_datetime` e `require_choice` executam validacoes constantes por campo.

| Operacao | Complexidade de tempo | Complexidade de espaco |
|---|---:|---:|
| Obter um texto | `O(m)` | `O(m)` |
| Validar um identificador inteiro | `O(1)` | `O(1)` |
| Validar uma data | `O(1)` | `O(1)` |
| Validar uma escolha de estado | `O(k)` | `O(1)` |
| Validar um valor monetario | `O(m)` | `O(m)` |

Em `form_text`, `m` representa o numero de caracteres do texto. Em `require_choice`, `k` representa o numero de opcoes validas. Como a maioria das listas tem tamanho fixo, esta operacao pode ser considerada `O(1)` na pratica.

## 4. Operacoes CRUD

Cada operacao de criacao, leitura, actualizacao ou eliminacao usa uma consulta parametrizada da base de dados.

### Inserir ou actualizar um registo

Exemplos:

- guardar hospede;
- guardar tipo de quarto;
- guardar quarto;
- guardar pagamento;
- guardar servico.

Com um indice apropriado para a chave primaria:

- Tempo medio: `O(1)` ou `O(log n)`;
- Pior caso sem indice util: `O(n)`;
- Espaco: `O(1)`.

O motor MySQL pode variar a complexidade real conforme o tipo de indice, quantidade de dados e plano de execucao.

### Eliminar um registo

A eliminacao procura o identificador e, depois, remove o registo:

- Tempo medio: `O(log n)`;
- Pior caso sem indice util: `O(n)`;
- Espaco: `O(1)`.

Se o registo tiver dados relacionados e existirem restricoes de chave estrangeira, a operacao pode ser rejeitada pela integridade referencial.

## 5. Deteccao de conflitos de reservas

Antes de inserir ou actualizar uma reserva activa, o sistema procura reservas que coincidam no mesmo quarto e periodo.

A condicao principal impede duas reservas sobrepostas no mesmo quarto:

```text
data_chegada_existente < data_partida_nova
E
data_partida_existente > data_chegada_nova
```

Consulta usada conceptualmente:

```sql
SELECT COUNT(*)
FROM reservas
WHERE id_quarto = ?
  AND estado IN ('pendente', 'confirmada', 'check_in')
  AND data_chegada < ?
  AND data_partida > ?;
```

### Complexidade

- Tempo ideal com indice composto sobre quarto e datas: `O(log n_r + k)`;
- Tempo sem indice util: `O(n_r)`;
- Espaco auxiliar: `O(1)`;
- `k`: numero de reservas coincidentes encontradas.

Esta validacao ocorre dentro de uma transaccao. Se existir conflito, a reserva nao e guardada.

## 6. Calculo do valor total da reserva

Ao guardar uma reserva, o sistema:

1. Pesquisa o preco do tipo de quarto;
2. Calcula o numero de noites;
3. Soma os servicos associados, quando se trata de uma reserva existente;
4. Calcula o valor final.

O numero de noites depende da diferenca entre duas datas e pode ser executado em `O(1)`.

A soma dos servicos usa uma consulta agregada:

- Tempo ideal: `O(log n_rs + k)`;
- Pior caso sem indice: `O(n_rs)`;
- Espaco auxiliar: `O(1)`.

## 7. Adicao e remocao de servicos

Ao adicionar um servico a uma reserva, o sistema:

1. Procura a reserva;
2. Verifica se esta activa;
3. Procura o preco do servico;
4. Insere a relacao reserva-servico;
5. Actualiza o valor total da reserva.

Cada passo usa consultas com identificadores. Na configuracao habitual com chave primaria indexada:

- Tempo: `O(1)` por consulta;
- Espaco: `O(1)`;
- Tempo total de uma operacao: `O(1)`, relativamente ao numero de registos.

Ao remover, o sistema procura primeiro a relacao e depois actualiza o total da reserva:

- Tempo esperado: `O(1)` por consulta;
- Espaco: `O(1)`.

O uso de transaccoes garante que a eliminacao e a actualizacao do valor sejam realizadas juntas ou canceladas juntas.

## 8. Consultas usadas no carregamento da pagina

Antes da exibicao, `gestao.php` carrega varias listas da base de dados:

| Conjunto carregado | Operacao principal |
|---|---|
| Hospedes | consulta com ordenacao por nome |
| Tipos de quarto | consulta com ordenacao por nome |
| Quartos | consulta com join e ordenacao |
| Reservas | consulta com joins e ordenacao |
| Pagamentos | consulta com joins e ordenacao |
| Servicos | consulta com ordenacao por nome |
| Consumos de servicos | consulta com joins e ordenacao |

Para uma consulta que retorna `n` registos, a complexidade do PHP para guardá-los em memoria e percorrê-los e:

- Tempo: `O(n)`;
- Espaco: `O(n)`.

A ordenacao realizada pela base de dados depende dos indices:

- Com indice adequado: aproximadamente `O(n)` a `O(n log n)`;
- Sem indice adequado: `O(n log n)` no pior caso.

## 9. Consultas do resumo

O resumo utiliza contagens separadas para:

- pagamentos pagos;
- quartos disponiveis;
- reservas activas;
- chegadas do dia;
- partidas do dia;
- quartos ocupados;
- quartos em manutencao;
- reservas de hoje.

Com indices sobre estado e data:

- Tempo por consulta: `O(log n + k)`;
- Espaco por consulta: `O(1)`.

A consulta das reservas de hoje usa joins e pode devolver `nhoje` registos:

- Tempo ideal: `O(log n_r + nhoje)`;
- Espaco: `O(nhoje)`.

O armazenamento em PHP destas reservas tem complexidade `O(nhoje)`.

## 10. Percursos utilizados para gerar HTML

Cada tabela percorre a colecao recebida da base de dados uma vez.

| Estrutura | Complexidade de tempo | Complexidade de espaco |
|---|---:|---:|
| Percorrer hospedes | `O(n_h)` | `O(1)` auxiliar |
| Percorrer tipos de quarto | `O(n_q_tipo)` | `O(1)` auxiliar |
| Percorrer quartos | `O(n_q)` | `O(1)` auxiliar |
| Percorrer reservas | `O(n_r)` | `O(1)` auxiliar |
| Percorrer pagamentos | `O(n_p)` | `O(1)` auxiliar |
| Percorrer servicos | `O(n_s)` | `O(1)` auxiliar |
| Percorrer consumos | `O(n_rs)` | `O(1)` auxiliar |

O HTML gerado ocupa memoria proporcional ao numero de linhas produzidas. Assim, o espaco total da resposta pode ser considerado `O(n)` no pior caso da aba com mais registos.

## 10.1. Pesquisa de reservas

A pesquisa da aba Reservas combina um filtro textual com um filtro opcional por estado. Primeiro, o sistema gera uma cadeia com os dados pesquisaveis da reserva e, em seguida, aplica `stripos` a cada registo.

- Pesquisa por texto: `O(n_r x m)`;
- Filtro por estado: `O(n_r)`;
- Resultado filtrado armazenado em PHP: `O(r)`, onde `r` e o numero de reservas encontradas;
- Caso medio: `O(n_r)`;
- Pior caso quando todos os textos forem comparados: `O(n_r x m)`;
- `m`: comprimento medio da cadeia pesquisavel.

## 11. Complexidade global da pagina

O ficheiro actualmente carrega todas as principais colecoes antes de verificar a aba seleccionada.

Por isso, o carregamento de uma pagina pode ser aproximado por:

```text
O(n_h + n_q_tipo + n_q + n_r + n_p + n_s + n_rs)
```

considerando o tempo PHP, a transferencia dos dados e os percursos de listagem.

O espaco de memoria usado pelas listas carregadas e:

```text
O(n_h + n_q_tipo + n_q + n_r + n_p + n_s + n_rs)
```

Esta estrategia simplifica a implementacao, mas nao escala bem se o hotel tiver muitos historicos, porque todas as reservas, pagamentos e consumos sao carregados em cada pedido.

## 12. Operacoes no pior caso

| Operacao | Tempo sem indices | Tempo com indices |
|---|---:|---:|
| Guardar hospede/quarto/servico | `O(n)` | `O(1)` a `O(log n)` |
| Eliminar registo | `O(n)` | `O(1)` a `O(log n)` |
| Confirmar conflito de reserva | `O(n_r)` | `O(log n_r + k)` |
| Somar servicos da reserva | `O(n_rs)` | `O(log n_rs + k)` |
| Listar reservas | `O(n_r)` | `O(n_r)` |
| Gerar toda a pagina | `O(n_h + n_q + n_r + n_p + n_s + n_rs)` | `O(n_h + n_q + n_r + n_p + n_s + n_rs)` |

## 13. Possiveis optimizacoes

Para melhorar a escalabilidade, podem ser aplicadas estas melhorias:

1. Carregar apenas os dados da aba seleccionada.
2. Implementar paginacao nas tabelas.
3. Criar indices sobre datas e estados das reservas.
4. Criar indice composto para conflitos de reserva:

```sql
CREATE INDEX idx_reservas_quarto_periodo_estado
ON reservas (id_quarto, data_chegada, data_partida, estado);
```

5. Criar indices sobre estados de pagamentos e quartos.
6. Limitar consultas historicas por periodo.
7. Guardar agregados diarios de pagamentos e ocupacao.
8. Executar contagens em consultas SQL em vez de contar colecoes completas em PHP.

## 14. Conclusao

A maior parte das operacoes individuais do sistema tem complexidade constante ou logaritmica quando existem indices apropriados.

Os principais custos aparecem no carregamento simultaneo de todas as colecoes e no percurso das listas para gerar o HTML. Com tabelas pequenas, o desempenho e adequado. Para um volume maior de reservas e historico financeiro, a implementacao deve aplicar paginacao, indices compostos e carregamento condicionado por aba.
