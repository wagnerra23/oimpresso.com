// @memcofre
//   tela: /connector/documentacao
//   module: Connector
//   stories: US-CONN-013
//   permissao: administrador da empresa
//
// Charter: ./Documentacao.charter.md · Casos: ./Documentacao.casos.md
// Documentação da API para quem integra outro sistema: a lista vem das rotas e o português, de Config/documentacao.php.
import { useMemo, useState, type ReactNode } from 'react';
import { Deferred, Link } from '@inertiajs/react';
import { Search } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import EmptyState from '@/Components/shared/EmptyState';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

export interface Campo { onde: string; nome: string; tipo: string; obrigatorio: boolean; significa: string; exemplo: string | null }
export interface Chamada { assunto: string; chave: string; metodo: string; caminho: string; faz: string; campos: Campo[]; resposta: string | null }
interface Props { endereco: string; por_minuto_empresa: number; avisos: Array<{ chave: string; nome: string; vai: string }>; chamadas?: Chamada[] }

const card = 'rounded-md border p-4 text-sm';
const codigo = 'overflow-x-auto rounded-md border bg-muted p-3 font-mono text-xs';
const semAcento = (t: string) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

function Entrar({ endereco }: { endereco: string }) {
  return (
    <section className={card} data-contract="documentacao-entrar">
      <h2 className="mb-2 font-semibold">Como entrar</h2>
      <ol className="mb-3 list-decimal space-y-1 pl-5">
        <li>Peça à equipe do oimpresso uma credencial para o seu sistema: ela traz <code>client_id</code> e <code>client_secret</code>.</li>
        <li>Troque a credencial e o usuário por um token. Crie um usuário só para a integração, com a função mais simples que resolva.</li>
        <li>Mande o token em toda chamada. A empresa é sempre a do usuário do token.</li>
      </ol>
      <pre className={codigo}>{`curl -X POST ${endereco}/oauth/token \\
  -d grant_type=password -d client_id=SEU_ID -d client_secret=SEU_SEGREDO \\
  -d username=USUARIO -d password=SENHA

curl ${endereco}/connector/api/product?per_page=20 \\
  -H "Accept: application/json" -H "Authorization: Bearer SEU_TOKEN"`}</pre>
    </section>
  );
}

function Regras({ porMinuto }: { porMinuto: number }) {
  const linhas: Array<[string, ReactNode]> = [
    ['Permissão', 'O token vê e faz o mesmo que o usuário dele nas telas. Sem a permissão, a resposta é 403.'],
    ['Limite', <>120 chamadas por minuto por usuário em cada endereço de rede, e 600 por usuário.{porMinuto > 0 && ` A empresa toda pode fazer ${porMinuto} por minuto.`} Passou, a resposta é 429 com <code>Retry-After</code>: espere esses segundos.</>],
    ['Repetir', <>Ao gravar, mande <code>Idempotency-Key</code> com um código seu (8 a 100 letras ou números). Se a internet cair, repita com o mesmo código: a gravação acontece uma vez só.</>],
    ['Páginas', <>As listas aceitam <code>per_page</code> e <code>page</code>. A resposta traz <code>links</code> e <code>meta</code> com o total.</>],
    ['Números', 'Valor e quantidade usam ponto decimal: 1234.50.'],
    ['Datas', 'aaaa-mm-dd hh:mm:ss, no fuso da empresa.'],
  ];
  return (
    <section className={card} data-contract="documentacao-regras">
      <h2 className="mb-2 font-semibold">O que vale em toda chamada</h2>
      <dl className="grid gap-x-3 gap-y-2 sm:grid-cols-[6rem_1fr]">
        {linhas.map(([k, v]) => <div key={k} className="contents"><dt className="text-muted-foreground">{k}</dt><dd>{v}</dd></div>)}
      </dl>
      <h3 className="mb-1 mt-3 font-semibold">Quando dá errado</h3>
      <ul className="list-disc space-y-1 pl-5">
        <li><b>401:</b> o token falta, venceu ou foi cancelado. Peça outro.</li>
        <li><b>403:</b> o usuário não pode, ou o plano da empresa não inclui.</li>
        <li><b>404:</b> o registro não existe nesta empresa.</li>
        <li><b>422:</b> um campo está errado; <code>errors</code> diz qual.</li>
        <li><b>429:</b> chamadas demais em um minuto.</li>
      </ul>
    </section>
  );
}

function UmaChamada({ c }: { c: Chamada }) {
  return (
    <details className="border-b py-2">
      <summary className="cursor-pointer text-sm">
        <span className="mr-2 inline-block w-16 font-mono text-xs font-semibold">{c.metodo}</span>
        <span className="font-mono text-xs">/connector/api/{c.caminho}</span>
        <span className="mt-1 block text-muted-foreground">{c.faz}</span>
      </summary>
      <div className="mt-2 flex flex-col gap-3 pb-2">
        {c.campos.length > 0 && (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead><tr className="border-b text-left text-xs text-muted-foreground"><th className="py-1 pr-3">Campo</th><th className="pr-3">Onde vai</th><th className="pr-3">Tipo</th><th>O que é</th></tr></thead>
              <tbody>{c.campos.map((f, i) => (
                <tr key={`${f.nome}-${i}`} className="border-b align-top">
                  <td className="py-1 pr-3 font-mono text-xs">{f.nome}{f.obrigatorio && <span className="ml-1 font-sans text-destructive">obrigatório</span>}</td>
                  <td className="pr-3 text-xs">{f.onde}</td>
                  <td className="pr-3 text-xs">{f.tipo}</td>
                  <td>{f.significa}{f.exemplo && <span className="text-muted-foreground"> Ex.: <code>{f.exemplo}</code></span>}</td>
                </tr>))}</tbody>
            </table>
          </div>
        )}
        {c.resposta && <div><h4 className="mb-1 text-xs font-semibold">Resposta</h4><pre className={`${codigo} max-h-80`}>{c.resposta}</pre></div>}
      </div>
    </details>
  );
}

export function Chamadas({ chamadas }: { chamadas: Chamada[] }) {
  const [q, setQ] = useState('');
  const grupos = useMemo(() => {
    const busca = semAcento(q.trim());
    const m = new Map<string, Chamada[]>();
    for (const c of chamadas) {
      if (busca && !semAcento(`${c.metodo} ${c.caminho} ${c.faz} ${c.assunto} ${c.campos.map(f => f.nome).join(' ')}`).includes(busca)) continue;
      m.set(c.assunto, [...(m.get(c.assunto) ?? []), c]);
    }
    return [...m.entries()];
  }, [chamadas, q]);
  const achadas = grupos.reduce((n, [, l]) => n + l.length, 0);

  return (
    <section data-contract="documentacao-chamadas" className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-2">
        <h2 className="font-semibold">Chamadas</h2>
        <div className="relative min-w-64 flex-1">
          <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input className="cw-input-icon-left" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Procurar: venda, estoque, per_page…" aria-label="Procurar chamada" />
        </div>
        <span className="text-xs text-muted-foreground" role="status">{q.trim() ? `${achadas} de ${chamadas.length}` : `${chamadas.length} chamadas`}</span>
      </div>
      {grupos.map(([assunto, lista]) => (
        <section key={assunto}><h3 className="font-semibold">{assunto}</h3>{lista.map((c) => <UmaChamada key={c.chave} c={c} />)}</section>
      ))}
      {achadas === 0 && <EmptyState variant="search" title={`Nada com “${q}”`} description="A busca olha o caminho, a explicação e o nome dos campos." action={<Button variant="outline" onClick={() => setQ('')}>Limpar busca</Button>} />}
    </section>
  );
}

function Avisos({ avisos }: { avisos: Props['avisos'] }) {
  return (
    <section className={card} data-contract="documentacao-avisos">
      <h2 className="mb-2 font-semibold">Ser avisado em vez de perguntar</h2>
      <p>O sistema chama o seu endereço na hora em que algo acontece. O aviso leva só o tipo e os números dos registros; os dados você busca pela API.</p>
      <ul className="my-2 list-disc space-y-1 pl-5">{avisos.map((a) => <li key={a.chave}><b>{a.nome}</b> (<code>{a.chave}</code>): {a.vai}</li>)}</ul>
      <p className="mb-2">Confira se o aviso é nosso: o cabeçalho <code>X-Oimpresso-Signature</code> traz <code>t</code> e <code>v1</code>. Calcule o HMAC-SHA256 de <code>t.corpo</code> com o segredo do destino e compare com <code>v1</code>. Responda 200 em até 10 segundos; sem isso, tentamos de novo até 5 vezes.</p>
      <pre className={codigo}>{`[t, v1] = cabeçalho sem "t=" e "v1=", separado por vírgula
certo = HMAC_SHA256(segredo, t + "." + corpo) == v1
X-Oimpresso-Delivery identifica o aviso: se chegar repetido, ignore`}</pre>
    </section>
  );
}

function Documentacao({ endereco, por_minuto_empresa, avisos, chamadas }: Props) {
  return (
    <div className="pb-8">
      <PageHeader title="Documentação da API" subtitle="Para ligar outro sistema ao oimpresso"
        actions={<>
          <Button asChild size="sm" variant="outline"><a href="/connector/documentacao/openapi.json" download>Baixar para o Postman</a></Button>
          <Button asChild size="sm" variant="outline"><Link href="/seguranca">Voltar para Segurança</Link></Button>
        </>} />
      <div className="flex flex-col gap-4 px-6 pt-4">
        <div className="grid items-start gap-4 lg:grid-cols-2"><Entrar endereco={endereco} /><Regras porMinuto={por_minuto_empresa} /></div>
        <Avisos avisos={avisos} />
        <Deferred data="chamadas" fallback={<p className="text-sm text-muted-foreground">Carregando as chamadas…</p>}><Chamadas chamadas={chamadas ?? []} /></Deferred>
      </div>
    </div>
  );
}

Documentacao.layout = (page: ReactNode) => <AppShellV2 title="Documentação da API">{page}</AppShellV2>;

export default Documentacao;
