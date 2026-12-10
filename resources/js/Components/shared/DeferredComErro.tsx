// `<Deferred>` com ESTADO DE ERRO — o padrão do DS para prop adiada (`Inertia::defer`) que não chega.
//
// O PROBLEMA. O `<Deferred>` do Inertia mostra o `fallback` enquanto a prop está `undefined`.
// Se a segunda requisição (a que traz as props adiadas) FALHA — 500, 503 do deploy, rede caída —,
// a prop nunca chega e o esqueleto fica girando para sempre: a tela parece "carregando" quando já
// desistiu, sem mensagem e sem saída. O `rescue` do `<Deferred>` (docs v3, "Error Handling") só
// acende para prop que o SERVIDOR marcou com `Inertia::defer(..., rescue: true)`, e o adapter
// Laravel instalado (`inertiajs/inertia-laravel` v3.0.6) não tem esse parâmetro — então o cliente
// precisa descobrir sozinho.
//
// O CRITÉRIO DE FALHA é o mais simples que não mente: uma visita que PEDIU estas props (`only`)
// terminou (`finish`) e alguma delas continua `undefined`. Cobre os três jeitos de falhar sem
// distinguir — para quem opera importa "não veio, tente de novo". Não há relógio: conexão lenta
// nunca vira erro, porque enquanto a requisição está em voo não houve `finish`. Visita cancelada ou
// interrompida por outra (o usuário navegou, um reload novo substituiu o anterior) também não
// conta: o dado não "falhou", outra visita vai decidir.
//
// Por que ler um ref no `finish`: o swap de página do Inertia (React) roda em `flushSync`, então
// quando o `finish` dispara as props novas já estão commitadas e o ref já foi atualizado pelo
// render. Ler `usePage()` dentro do listener veria o valor do render em que o efeito nasceu.
//
// O MODAL DO INERTIA. Quando a resposta da carga adiada não é Inertia (o HTML de um 500/503), o
// core abre `dialog#inertia-error-dialog` por cima da tela, a menos que algum ouvinte cancele o
// evento `httpException` (docs v3, Events → "Canceling Events": `httpException` e `networkError`
// são canceláveis). A carga adiada nasce dentro do core, sem `onHttpException` próprio. O evento
// não diz qual visita falhou (`detail` só traz `response`), então o hook cancela SÓ enquanto uma
// carga DESTE componente está em voo — entre o `start` e o `finish` dela. Visita de outra parte
// que falhe no mesmo instante continua com o comportamento padrão.
//
// ORIGEM. A lógica de detecção é a do Patrimônio (`Pages/Patrimonio/_shared/falhaDeferida.ts`,
// UC-PAT-13 e irmãos, medida em produção em 2026-11-05/06), promovida ao DS para servir qualquer
// tela. A cópia do Patrimônio passa a importar daqui no passo de adoção; até lá as duas são iguais
// no critério, e esta acrescenta só o filtro de visita cancelada/interrompida.
//
// Uso (RUNBOOK-inertia-defer-pattern §4.4):
//
//   <DeferredComErro data="dre" fallback={<Skeleton className="h-64 w-full" />}>
//     <TabelaDre linhas={dre!} />
//   </DeferredComErro>

import { Deferred, router, usePage } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import * as React from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';

import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';

type VisitaVista = { only?: string[]; cancelled?: boolean; interrupted?: boolean };
type EventoVisita = { detail: { visit: VisitaVista } };
type Ouvir = (nome: string, cb: (e: EventoVisita) => boolean | void) => () => void;

export interface FalhaDeferida {
  /** A visita que pediu estas props terminou e alguma não veio. */
  falhou: boolean;
  /** Pede só estas props de novo, sem o diálogo de erro do Inertia (a tela já mostra o seu). */
  tentarDeNovo: () => void;
  /** Uma nova tentativa está em voo. */
  tentando: boolean;
}

/**
 * Detecta a falha da carga adiada das `chaves`. Use direto só quando a tela precisa de um estado
 * de erro próprio; o caso comum é o `<DeferredComErro>`, que já traz o estado do DS.
 */
export function useFalhaDeferida(chaves: string[]): FalhaDeferida {
  const { props } = usePage();
  const propsRef = useRef<Record<string, unknown>>(props as Record<string, unknown>);
  propsRef.current = props as Record<string, unknown>;

  const chave = chaves.join('|');
  const chavesRef = useRef(chaves);
  chavesRef.current = chaves;

  const [falhou, setFalhou] = useState(false);
  const [tentando, setTentando] = useState(false);

  useEffect(() => {
    const pede = (visita: VisitaVista) =>
      (visita.only ?? []).some((k) => chavesRef.current.includes(k));
    const on = router.on as unknown as Ouvir | undefined;
    // Router sem `on` só existe em teste que mocka o Inertia pela metade; em produção o método
    // sempre existe. Sem ouvir eventos o componente nunca acusa falha — fica como o `<Deferred>`.
    if (typeof on !== 'function') return undefined;

    // Cargas DESTE componente em voo. Contador, não booleano: o Inertia carrega grupos adiados em
    // paralelo, e o `finish` de um não pode liberar o modal enquanto o outro ainda corre.
    let emVoo = 0;

    const tirarInicio = on('start', (e) => {
      const visita = e.detail.visit;
      if (pede(visita)) emVoo += 1;
      // Visita cheia (sem `only`) recomeça a página: a próxima carga adiada decide de novo.
      if (pede(visita) || !(visita.only && visita.only.length)) setFalhou(false);
    });
    const tirarFim = on('finish', (e) => {
      const visita = e.detail.visit;
      if (!pede(visita)) return;
      emVoo = Math.max(0, emVoo - 1);
      setTentando(false);
      // Cancelada/interrompida não é falha: quem a substituiu (ou a navegação) decide.
      if (visita.cancelled || visita.interrupted) return;
      setFalhou(chavesRef.current.some((k) => propsRef.current[k] === undefined));
    });
    // `false` cancela o evento: sem modal por cima, o componente mostra o seu estado de erro.
    const calarSeForNossa = () => (emVoo > 0 ? false : undefined);
    const tirarHttp = on('httpException', calarSeForNossa);
    const tirarRede = on('networkError', calarSeForNossa);
    return () => {
      tirarInicio();
      tirarFim();
      tirarHttp();
      tirarRede();
    };
  }, [chave]);

  // A prop chegou por outro caminho (um reload da página, polling): o erro deixa de ser verdade.
  const todasChegaram = chaves.every(
    (k) => (props as Record<string, unknown>)[k] !== undefined,
  );
  useEffect(() => {
    if (todasChegaram) setFalhou(false);
  }, [todasChegaram]);

  const tentarDeNovo = useCallback(() => {
    setTentando(true);
    setFalhou(false);
    router.reload({
      only: chavesRef.current,
      onHttpException: () => false,
      onNetworkError: () => false,
    } as never);
  }, []);

  return { falhou: falhou && !todasChegaram, tentarDeNovo, tentando };
}

type FilhosDeferred = React.ReactNode | ((p: { reloading: boolean }) => React.ReactNode);

export interface DeferredComErroProps {
  /** As mesmas chaves do `<Deferred>`: uma prop adiada ou várias. */
  data: string | string[];
  /** O esqueleto do `<Deferred>`. Também é o que aparece enquanto "Tentar de novo" está em voo. */
  fallback: React.ReactNode;
  /** O conteúdo, como no `<Deferred>` (aceita a função com `{ reloading }`). */
  children: FilhosDeferred;
  /** O que não carregou, se a tela quiser dizer. Padrão: "Não foi possível carregar esta parte." */
  titulo?: string;
  className?: string;
}

const TITULO_PADRAO = 'Não foi possível carregar esta parte.';

/**
 * `<Deferred>` que não fica preso no esqueleto: se a carga adiada falhar, mostra o `Alert` do DS
 * com "Tentar de novo", que recarrega só estas props.
 */
export default function DeferredComErro({
  data,
  fallback,
  children,
  titulo = TITULO_PADRAO,
  className,
}: DeferredComErroProps) {
  const chaves = Array.isArray(data) ? data : [data];
  const falha = useFalhaDeferida(chaves);

  // FOCO. O primeiro erro não move o foco: o usuário pode estar em outro lugar da tela, e o
  // `role="alert"` do `Alert` já anuncia. Depois de "Tentar de novo" o botão sai da tela (entra o
  // esqueleto) e o foco cairia no `body`; se a nova tentativa também falhar, o foco volta para o
  // botão — só quando ainda está "perdido" (no `body`), nunca tirando de onde o usuário o pôs.
  const botaoRef = useRef<HTMLButtonElement | null>(null);
  const voltarFoco = useRef(false);
  useEffect(() => {
    if (!falha.falhou || !voltarFoco.current) return;
    voltarFoco.current = false;
    const ativo = typeof document !== 'undefined' ? document.activeElement : null;
    if (!ativo || ativo === document.body) botaoRef.current?.focus();
  }, [falha.falhou]);

  if (falha.tentando) {
    return (
      <div aria-busy="true" data-slot="deferred-com-erro" data-estado="tentando">
        {fallback}
      </div>
    );
  }

  if (falha.falhou) {
    const tentar = () => {
      voltarFoco.current = true;
      falha.tentarDeNovo();
    };
    return (
      <Alert
        variant="destructive"
        data-slot="deferred-com-erro"
        data-estado="erro"
        className={className}
      >
        <AlertTriangle />
        <AlertTitle>{titulo}</AlertTitle>
        <AlertDescription>
          <p>Nada foi perdido. Tente de novo; se continuar, avise o suporte.</p>
          <Button ref={botaoRef} type="button" variant="outline" size="sm" onClick={tentar}>
            Tentar de novo
          </Button>
        </AlertDescription>
      </Alert>
    );
  }

  return (
    <Deferred data={data} fallback={fallback}>
      {children as never}
    </Deferred>
  );
}
