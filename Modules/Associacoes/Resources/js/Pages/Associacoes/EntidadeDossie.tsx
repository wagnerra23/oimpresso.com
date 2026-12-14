// @memcofre
//   tela: /associacoes/mapa/{id}/dossie
//   module: Associacoes
//   stories: US-ASSOC-031 (UC-ENTDOS-00..07)
//   permissao: superadmin (empresa da plataforma)
//
// Dossiê da entidade (protótipo PlatEntidadeDossie, [W] 2026-12-03): a entidade mapeada que ainda
// não é cliente, no mesmo padrão dos dossiês do paciente e da associação — peças comuns de
// `@/Components/shared/Dossie`, cada bloco com a origem do dado, "Levar para a conversa" e
// "Baixar PDF (A4)". Os blocos chegam prontos do DossieDaEntidade (os mesmos do PDF).
// Layout só por primitivos (Stack/Grid — ADR 0253); cores só por token do DS.
import AppShellV2 from '@/Layouts/AppShellV2';
import { useState, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { toast } from 'sonner';
import { Grid, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { DossieCabecalho, DossieCartao, DossieFaixa, type EtiquetaDossie, type LinhaDossie } from '@/Components/shared/Dossie';

interface Bloco {
  chave: string;
  titulo: string;
  meta: string;
  origem: string;
  linhas: LinhaDossie[];
  vazio: string;
  nota: string | null;
}

interface Props {
  dossie: {
    entidade: { id: number; titulo: string; nome: string; sigla: string | null; cidade: string | null; uf: string | null; cnpj: string | null };
    linha: string;
    etiquetas: EtiquetaDossie[];
    cliente: { id: number; url: string } | null;
    blocos: Bloco[];
    texto_conversa: string;
  };
  urls: { pdf: string; mapa: string };
}

export default function EntidadeDossie({ dossie, urls }: Props) {
  const { entidade: e, cliente } = dossie;
  // O toast some sozinho; o resultado da cópia fica também na tela (e é anunciado ao leitor de tela).
  const [copia, setCopia] = useState<{ ok: boolean; texto: string } | null>(null);

  async function levarParaConversa() {
    try {
      await navigator.clipboard.writeText(dossie.texto_conversa);
      toast.success('Resumo copiado. Cole na conversa com a entidade.');
      setCopia({ ok: true, texto: 'Resumo copiado. Cole na conversa com a entidade (WhatsApp ou e-mail).' });
    } catch {
      toast.error('Não deu para copiar. Baixe o PDF e envie na conversa.');
      setCopia({ ok: false, texto: 'Não deu para copiar o resumo. Use "Baixar PDF (A4)" e envie o arquivo na conversa.' });
    }
  }

  return (
    <Stack gap={4} className="mx-auto w-full max-w-6xl p-3 sm:p-6" data-screen-label="Dossiê da entidade">
      <DossieCabecalho
        nome={e.titulo}
        trilha={`Plataforma › Entidades › ${e.titulo} › Dossiê`}
        linha={dossie.linha}
        etiquetas={dossie.etiquetas}
        tranca={cliente ? 'Montado pela plataforma · já é cliente' : 'Montado pela plataforma · ainda não é cliente'}
        acoes={
          <>
            <Button variant="outline" onClick={levarParaConversa} data-contract="dossie-conversa" title="Copia um resumo do dossiê para colar no WhatsApp ou no e-mail">Levar para a conversa</Button>
            <Button asChild data-contract="dossie-pdf"><a href={urls.pdf} aria-label={`Baixar o dossiê de ${e.titulo} em PDF (A4)`}>Baixar PDF (A4)</a></Button>
          </>
        }
      />

      <p role={copia && !copia.ok ? 'alert' : 'status'} aria-live="polite" className={copia ? (copia.ok ? 'text-sm text-muted-foreground' : 'text-sm text-destructive') : 'sr-only'}>
        {copia?.texto ?? ''}
      </p>

      {cliente ? (
        <DossieFaixa titulo="Já é cliente.">
          O dossiê completo agora vive na empresa dela.{' '}
          <Link href={cliente.url} className="font-medium text-primary hover:underline">Abrir o dossiê da associação</Link>
        </DossieFaixa>
      ) : (
        <DossieFaixa titulo="Antes de ser cliente.">
          Mesmo Dossiê das associações, montado com o que você levantou: dados da Receita, documentos que conseguiu, sua
          pesquisa de nível e as leis da cidade. É o argumento da conversa: o que ela já pode pedir e o que falta. Na ativação,
          tudo vai para a empresa dela.
        </DossieFaixa>
      )}

      <Grid gap={4} className="lg:grid-cols-2" data-contract="dossie-blocos" role="region" aria-label={`Blocos do dossiê de ${e.titulo}`}>
        {dossie.blocos.map((b) => (
          <DossieCartao key={b.chave} id={`entdos-${b.chave}`} titulo={b.titulo} meta={b.meta} origem={b.origem.replace(/^origem:\s*/, '')} linhas={b.linhas} vazio={b.vazio}>
            {b.nota && <p className="mt-2 text-xs text-muted-foreground">{b.nota}</p>}
          </DossieCartao>
        ))}
      </Grid>

      <p className="text-xs text-muted-foreground">
        Os dados vêm da ficha da entidade no <Link href={urls.mapa} className="text-primary hover:underline">mapeamento</Link>. Para corrigir, edite lá: este dossiê só lê.
      </p>
    </Stack>
  );
}

EntidadeDossie.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
