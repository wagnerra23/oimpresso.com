// "O que o gerente sabe de você" (onda C): a memória única do dono. Regras, pessoas, pendências e
// preferências, cada uma com a origem: o dono disse, ou palpite do gerente. Palpite não muda nada
// no motor até o dono confirmar. Pendência vencida vem primeiro. Tudo dá para mudar e apagar.
// Também se anota pela conversa: "lembra que ...", "esquece ...", "já falei com o João".
// Lê a prop `memoria` da tela do motor; só o dono muda (o servidor confere).

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Segmented } from '@/Components/ui/segmented';

type Tipo = 'regra' | 'pessoa' | 'pendencia' | 'preferencia';

type Item = {
  id: string;
  tipo: Tipo;
  origem: 'dono' | 'palpite';
  chave: string | null;
  texto: string;
  vale_no_motor: boolean;
  editavel: boolean;
  apagavel: boolean;
  vence_em: string | null;
  vencida: boolean;
  hoje: boolean;
  pessoa: { tipo: string; id: number; nome: string } | null;
  segurados: { acao: string; titulo: string; em: string }[];
  segurados_total: number;
};

type Memoria = {
  instalada: boolean;
  ja_falei_dias: number;
  regras: Item[];
  pessoas: Item[];
  pendencias: Item[];
  preferencias: Item[];
  palpites: Item[];
  total: number;
};

const TIPOS: { value: Tipo; label: string }[] = [
  { value: 'regra', label: 'Regra' },
  { value: 'pessoa', label: 'Pessoa' },
  { value: 'pendencia', label: 'Pendência' },
  { value: 'preferencia', label: 'Preferência' },
];

const DIAS = [3, 7, 14, 30];

const dataBr = (iso: string) => iso.split('-').reverse().join('/');

function Linha({ item }: { item: Item }) {
  const [editando, setEditando] = useState(false);
  const [texto, setTexto] = useState(item.texto);
  const [vence, setVence] = useState(item.vence_em ?? '');
  const base = `/forja/motor/memoria/${item.id}`;
  const jaFalei = item.chave === 'ja_falei';

  const salvar = () => {
    const dados: Record<string, string> = {};
    if (!jaFalei && texto.trim() !== item.texto) dados.texto = texto.trim();
    if (vence !== '' && vence !== (item.vence_em ?? '')) dados.vence_em = vence;
    router.patch(base, dados, { preserveScroll: true, onSuccess: () => setEditando(false) });
  };
  const apagar = () => router.delete(base, { preserveScroll: true });

  return (
    <li data-testid={`motor-memoria-${item.id}`} className="space-y-1 py-2">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="flex min-w-0 flex-1 flex-wrap items-center gap-2">
          {item.tipo === 'pendencia' && item.vencida && <Badge variant="danger">Vencida</Badge>}
          {item.tipo === 'pendencia' && item.hoje && <Badge variant="warning">Hoje</Badge>}
          {item.tipo === 'pendencia' && item.vence_em && !item.vencida && !item.hoje && (
            <Badge variant="neutral">{dataBr(item.vence_em)}</Badge>
          )}
          {item.vale_no_motor ? <Badge variant="info">O motor aplica</Badge> : item.tipo === 'regra' && <Badge variant="neutral">Anotada</Badge>}
          <span className="break-words">{item.texto}</span>
        </div>
        <div className="flex gap-1">
          {(item.editavel || jaFalei) && !editando && (
            <Button size="sm" variant="ghost" onClick={() => setEditando(true)}>
              Mudar
            </Button>
          )}
          {item.apagavel && (
            <Button size="sm" variant="ghost" onClick={apagar}>
              Apagar
            </Button>
          )}
        </div>
      </div>
      {jaFalei && item.segurados.length > 0 && (
        <p className="text-xs text-muted-foreground">
          Segurei por causa disso: {item.segurados.map((s) => s.titulo).join('; ')}
          {item.segurados_total > item.segurados.length ? ` e mais ${item.segurados_total - item.segurados.length}` : ''}.
        </p>
      )}
      {editando && (
        <div className="flex flex-wrap items-center gap-2">
          {!jaFalei && <Input value={texto} maxLength={300} onChange={(e) => setTexto(e.target.value)} aria-label="Texto" className="min-w-0 flex-1" />}
          {(item.tipo === 'pendencia' || jaFalei) && (
            <Input type="date" value={vence} onChange={(e) => setVence(e.target.value)} aria-label={jaFalei ? 'Até quando' : 'Vence em'} className="w-40" />
          )}
          <Button size="sm" onClick={salvar}>
            Salvar
          </Button>
          <Button size="sm" variant="ghost" onClick={() => setEditando(false)}>
            Voltar
          </Button>
        </div>
      )}
    </li>
  );
}

function Grupo({ titulo, itens, vazio }: { titulo: string; itens: Item[]; vazio: string }) {
  return (
    <section className="space-y-1">
      <h3 className="text-sm font-medium">{titulo}</h3>
      {itens.length === 0 ? (
        <p className="text-xs text-muted-foreground">{vazio}</p>
      ) : (
        <ul className="divide-y divide-border">
          {itens.map((i) => (
            <Linha key={i.id} item={i} />
          ))}
        </ul>
      )}
    </section>
  );
}

export default function MemoriaDoDono() {
  const props = usePage().props as { memoria?: Memoria; errors?: Record<string, string> };
  const memoria = props.memoria;
  const erro = props.errors?.memoria;
  const [tipo, setTipo] = useState<Tipo>('pendencia');
  const [texto, setTexto] = useState('');
  const [vence, setVence] = useState('');

  if (!memoria) return null;

  const anotar = () =>
    router.post(
      '/forja/motor/memoria',
      { tipo, texto: texto.trim(), vence_em: tipo === 'pendencia' && vence !== '' ? vence : null },
      { preserveScroll: true, onSuccess: () => { setTexto(''); setVence(''); } },
    );
  const dias = (d: number) => router.post('/forja/motor/memoria/ja-falei-dias', { dias: d }, { preserveScroll: true });
  const palpite = (id: string, acao: 'confirmar' | 'descartar') => router.post(`/forja/motor/memoria/${id}/${acao}`, {}, { preserveScroll: true });

  return (
    <Card data-contract="memoria-do-dono" className="mt-8">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">O que o gerente sabe de você</CardTitle>
        <p className="text-xs text-muted-foreground">
          Só você muda. Também pela conversa: "lembra que ...", "esquece ...", "já falei com o João".
        </p>
      </CardHeader>
      <CardContent className="space-y-5 text-sm">
        {!memoria.instalada && <p className="text-xs text-muted-foreground">A memória do gerente ainda não está disponível nesta instalação.</p>}
        {erro && (
          <p role="alert" className="text-xs text-destructive">
            {erro}
          </p>
        )}

        {memoria.palpites.length > 0 && (
          <section className="space-y-2" data-testid="motor-memoria-palpites">
            <h3 className="text-sm font-medium">Palpites do gerente</h3>
            <p className="text-xs text-muted-foreground">Palpite não muda nada no motor até você confirmar.</p>
            <ul className="divide-y divide-border">
              {memoria.palpites.map((p) => (
                <li key={p.id} data-testid={`motor-memoria-${p.id}`} className="flex flex-wrap items-center justify-between gap-2 py-2">
                  <span className="flex flex-wrap items-center gap-2">
                    <Badge variant="warning">Palpite</Badge>
                    <span>{p.texto}</span>
                  </span>
                  <span className="flex gap-1">
                    <Button size="sm" onClick={() => palpite(p.id, 'confirmar')}>
                      Confirmar
                    </Button>
                    <Button size="sm" variant="ghost" onClick={() => palpite(p.id, 'descartar')}>
                      Descartar
                    </Button>
                  </span>
                </li>
              ))}
            </ul>
          </section>
        )}

        <Grupo titulo="Pendências" itens={memoria.pendencias} vazio='Nada pendente. Ex.: "lembra que preciso renovar o alvará dia 20".' />
        <Grupo titulo="Regras" itens={memoria.regras} vazio="Nenhuma regra. As de cliente (não cobrar, tom) também aparecem aqui." />
        <Grupo titulo="Pessoas" itens={memoria.pessoas} vazio='Ninguém anotado. Ex.: "lembra que a Ana é a contadora".' />
        <Grupo titulo="Preferências" itens={memoria.preferencias} vazio="Nenhuma preferência anotada." />

        <section className="space-y-2">
          <h3 className="text-sm font-medium">"Já falei com ele" segura por</h3>
          <div className="flex flex-wrap gap-2" role="group" aria-label="Dias do já falei">
            {DIAS.map((d) => (
              <Button key={d} size="sm" variant={memoria.ja_falei_dias === d ? 'secondary' : 'outline'} onClick={() => dias(d)}>
                {d} dias
              </Button>
            ))}
          </div>
          <p className="text-xs text-muted-foreground">
            Nesses dias o motor não propõe nada que mande algo à pessoa: cobrança, lembrete ou recado.
          </p>
        </section>

        <section className="space-y-2">
          <h3 className="text-sm font-medium">Anotar</h3>
          <Segmented value={tipo} onValueChange={(v) => setTipo(v as Tipo)} options={TIPOS} aria-label="Tipo" className="max-w-full flex-wrap" />
          <div className="flex flex-wrap items-center gap-2">
            <Input
              value={texto}
              maxLength={300}
              onChange={(e) => setTexto(e.target.value)}
              placeholder="O que o gerente deve lembrar"
              aria-label="O que lembrar"
              className="min-w-0 flex-1"
            />
            {tipo === 'pendencia' && <Input type="date" value={vence} onChange={(e) => setVence(e.target.value)} aria-label="Vence em" className="w-40" />}
            <Button size="sm" disabled={texto.trim().length < 3 || !memoria.instalada} onClick={anotar}>
              Anotar
            </Button>
          </div>
        </section>
      </CardContent>
    </Card>
  );
}
