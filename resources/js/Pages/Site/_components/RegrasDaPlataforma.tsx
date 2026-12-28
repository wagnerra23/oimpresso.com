// Regras que valem para todas as empresas, no fim de /situacao. Só chega para a equipe da plataforma.
import { type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';

export interface RegraDaPlataforma { chave: string; valor: boolean | number | string; do_servidor: boolean }

const TEXTOS: Record<string, [string, string]> = {
  pagina_de_situacao: ['Página de situação pública', 'Esta página abre para quem não tem login, e o aviso de parada aparece dentro do sistema.'],
  senha_em_todo_cadastro: ['Senha difícil em todo cadastro', 'Vale também para associação e pessoa de contato, em todas as empresas. Só para senha nova.'],
  pacote_confere_dependencia: ['Pacote confere os módulos', 'O pacote não é salvo com um módulo sem aquele de que ele depende. O que já existe continua podendo ser salvo.'],
  conector_por_minuto_empresa: ['Chamadas da API por minuto, por empresa', '0 não limita. Quem passar recebe o aviso de quanto esperar. O programa de mesa fica de fora.'],
  fila_em_rodizio: ['Empresas se revezam na fila', 'Trabalho em segundo plano roda um de cada empresa por vez: quem pede muito não atrasa os outros. Dentro da empresa, a ordem é a de chegada.'],
  guarda_apos_contrato_dias: ['Dias de guarda depois do fim do contrato', '0 não tem prazo. Com 90 ou mais, a empresa que saiu lê até quando os dados ficam, e depois disso você pode marcar a exclusão em Assinaturas. Nada se apaga sozinho.'],
  guardar_auditoria_meses: ['Meses de auditoria no banco', '0 guarda sempre. Depois do prazo (12 meses ou mais), ela vai para arquivo e continua conferida.'],
  app_versao_minima: ['Menor versão do aplicativo que ainda entra', 'Vazio aceita todas. Aplicativo que não informa a versão conta como antigo e para de entrar.'],
};

export function RegrasDaPlataforma({ regras }: { regras: RegraDaPlataforma[] }) {
  const { data, setData, put, processing, errors, recentlySuccessful } = useForm<Record<string, boolean | number | string>>(Object.fromEntries(regras.map((r) => [r.chave, r.valor])));
  const salvar = (e: FormEvent) => { e.preventDefault(); put('/situacao/regras', { preserveScroll: true }); };
  const erros = errors as Record<string, string | undefined>;

  return (
    <form onSubmit={salvar} data-contract="regras-da-plataforma">
      <Stack gap={4}>
        {regras.filter((r) => TEXTOS[r.chave]).map((r) => {
          const [titulo, ajuda] = TEXTOS[r.chave] ?? ['', ''];
          const v = data[r.chave];
          return (
            <Inline key={r.chave} justify="between" align="start" gap={4}>
              <div className="min-w-0">
                <Label htmlFor={`rp-${r.chave}`}>{titulo}</Label>
                <p className="text-xs text-muted-foreground">{ajuda}{r.do_servidor ? ' Definida no servidor: só muda lá.' : ''}</p>
                {erros[r.chave] ? <p role="alert" className="text-sm text-destructive">{erros[r.chave]}</p> : null}
              </div>
              {typeof v === 'boolean'
                ? <Switch id={`rp-${r.chave}`} checked={v} disabled={r.do_servidor} onCheckedChange={(x) => setData(r.chave, x)} />
                : <Input id={`rp-${r.chave}`} className="w-28 shrink-0" inputMode={typeof r.valor === 'number' ? 'numeric' : 'text'} disabled={r.do_servidor} value={String(v)} onChange={(e) => setData(r.chave, e.target.value)} />}
            </Inline>
          );
        })}
        <Inline gap={3}><Button type="submit" disabled={processing}>Salvar regras</Button>{recentlySuccessful ? <span role="status" className="text-sm text-muted-foreground">Salvo.</span> : null}</Inline>
      </Stack>
    </form>
  );
}
