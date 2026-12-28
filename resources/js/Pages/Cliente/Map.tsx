// W1-B3 Cliente/Map — split-screen mapa de clientes Inertia/React (MWART F3).
// Divergence ADR 0149: split-screen com mapa lateral — layout divergente do Index lista.
// Mapa = iframe OpenStreetMap embed (sem chave de API), ancorado em prototipo-ui/cowork/Wagner/cliente-mapa.jsx.
// Backend: ContactController::contactMap() — Inertia::render dual via config('mwart.cliente_map.enabled')

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowLeft, MapPin, Search } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { PageHeader } from '@/Components/PageHeader';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

interface MapContact {
  id: number;
  name: string;
  position: string | null;
  city: string | null;
  state: string | null;
  mobile: string | null;
}

interface ClienteMapPageProps {
  /** Os primeiros com posição registrada (o servidor manda no máximo 100). */
  contacts: MapContact[];
  /** Os primeiros da busca, quem tem posição na frente (no máximo 100). */
  all_contacts: MapContact[];
  totais: { com_posicao: number; todos: number; encontrados: number };
  busca: string;
}

// `contacts.position` e varchar(191) que guarda "lat, lng" — provado pelo consumidor
// legado (`resources/views/contact/contact_map.blade.php:93,101`: interpola a coluna crua
// dentro de um array JS e le `contact[1]`/`contact[2]` como lat/lng), nao por suposicao.
// Parser defensivo: so aceita DOIS numeros finitos dentro da faixa geografica. Qualquer
// outra coisa (endereco livre, lixo, vazio) devolve null e a tela cai no empty state que
// ja existia — a troca de provedor nao pode inventar mapa pra dado que nao e coordenada.
function coordsDe(position: string | null): { lat: number; lon: number } | null {
  if (!position) return null;
  const partes = position.split(',');
  if (partes.length !== 2) return null;
  const [latRaw, lonRaw] = partes;
  if (latRaw === undefined || lonRaw === undefined) return null;
  const lat = Number(latRaw.trim());
  const lon = Number(lonRaw.trim());
  if (!Number.isFinite(lat) || !Number.isFinite(lon)) return null;
  if (lat < -90 || lat > 90 || lon < -180 || lon > 180) return null;
  return { lat, lon };
}

// OSM embed nao pede chave de API — e o que a ancora de design usa
// (`prototipo-ui/cowork/Wagner/cliente-mapa.jsx:42,88`) e o que o anti-hook do charter pede
// ("nao envia lat,lng pra Google Maps"). `bbox` = janela pequena em volta do ponto;
// `marker` finca o pin. O DELTA equivale a ~1km de lado, perto do zoom 16 do link.
const BBOX_DELTA = 0.0045;
function osmEmbedSrc({ lat, lon }: { lat: number; lon: number }): string {
  const bbox = [lon - BBOX_DELTA, lat - BBOX_DELTA, lon + BBOX_DELTA, lat + BBOX_DELTA].join(',');
  return `https://www.openstreetmap.org/export/embed.html?bbox=${bbox}&layer=mapnik&marker=${lat},${lon}`;
}

const inteiro = (n: number) => n.toLocaleString('pt-BR');
const lugar = (c: MapContact) => [c.city, c.state].filter(Boolean).join(', ');

export default function ClienteMap({ contacts, all_contacts, totais, busca }: ClienteMapPageProps) {
  const [search, setSearch] = useState(busca);
  // O cliente inteiro, não só o id: a busca troca a lista e o mapa aberto não pode sumir por isso.
  const [selected, setSelected] = useState<MapContact | null>(contacts[0] ?? null);
  const pedida = useRef(busca);

  // A busca é do servidor (UC-CMAP-03): a lista tem só os primeiros 100 de todos os clientes.
  useEffect(() => {
    const q = search.trim();
    if (q === pedida.current) return;
    const espera = setTimeout(() => {
      pedida.current = q;
      router.get('/contacts/map', q ? { q } : {}, {
        only: ['all_contacts', 'totais', 'busca'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
      });
    }, 300);
    return () => clearTimeout(espera);
  }, [search]);

  const coords = coordsDe(selected?.position ?? null);

  return (
    <>
      <Head title="Mapa de clientes" />
      <PageHeader
        title="Mapa de clientes"
        subtitle={`${inteiro(totais.com_posicao)} cliente${totais.com_posicao === 1 ? '' : 's'} com posição registrada de ${inteiro(totais.todos)} no total`}
        actions={
          <Button variant="outline" size="sm" asChild>
            <a href="/contacts/customer">
              <ArrowLeft className="mr-1.5 h-4 w-4" />
              Voltar para clientes
            </a>
          </Button>
        }
      />

      <div className="grid max-w-7xl grid-cols-1 gap-4 px-6 pb-16 pt-4 md:grid-cols-3">
        <aside>
        <Stack gap={3}>
          <div className="relative">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
            <Input
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Buscar cliente ou cidade…"
              aria-label="Buscar cliente ou cidade"
              className="cw-input-icon-left"
            />
          </div>

          {all_contacts.length === 0 ? (
            <EmptyState icon="search" title="Nenhum cliente com esse termo" description="Confira o nome ou a cidade." />
          ) : (
            <>
              <ul className="max-h-[calc(100vh-18rem)] divide-y divide-border overflow-y-auto rounded-lg border border-border bg-card">
                {all_contacts.map((contact) => {
                  const temPosicao = coordsDe(contact.position) !== null;
                  const atual = contact.id === selected?.id;
                  return (
                    <li key={contact.id}>
                      <button
                        type="button"
                        onClick={() => setSelected(contact)}
                        aria-current={atual ? 'true' : undefined}
                        className={
                          'flex w-full items-start gap-2 p-3 text-left transition-colors ' +
                          (atual ? 'bg-primary/10' : 'hover:bg-muted/40')
                        }
                      >
                        <MapPin
                          size={14}
                          aria-hidden
                          className={
                            'mt-0.5 flex-shrink-0 ' +
                            (atual ? 'text-primary' : temPosicao ? 'text-success' : 'text-muted-foreground')
                          }
                        />
                        <span className="min-w-0 flex-1">
                          <span className="block truncate text-sm font-medium text-foreground">{contact.name}</span>
                          <span className="block truncate text-xs text-muted-foreground">{lugar(contact) || 'Sem cidade no cadastro'}</span>
                        </span>
                        {!temPosicao && <Badge variant="outline">Sem posição</Badge>}
                      </button>
                    </li>
                  );
                })}
              </ul>
              {totais.encontrados > all_contacts.length && (
                <p className="text-xs text-muted-foreground" role="status">
                  Mostrando {inteiro(all_contacts.length)} de {inteiro(totais.encontrados)}. Busque pelo nome ou pela cidade para achar os outros.
                </p>
              )}
            </>
          )}
        </Stack>
        </aside>

        <section className="flex h-[calc(100vh-14rem)] min-h-80 flex-col overflow-hidden rounded-lg border border-border bg-card md:col-span-2">
          <div className="border-b border-border px-4 py-3">
            <h2 className="text-sm font-semibold text-foreground">{selected?.name ?? 'Escolha um cliente na lista'}</h2>
            {selected && <p className="mt-0.5 text-xs text-muted-foreground">{lugar(selected) || 'Sem cidade no cadastro'}</p>}
          </div>

          <div className="flex flex-1 items-center justify-center bg-muted/30">
            {coords ? (
              <iframe
                title={`Mapa de ${selected?.name ?? 'cliente'}`}
                className="h-full w-full border-0"
                src={osmEmbedSrc(coords)}
                loading="lazy"
                referrerPolicy="no-referrer-when-downgrade"
              />
            ) : (
              <EmptyState
                icon="map-pin"
                title={selected ? 'Cliente sem posição registrada' : 'O mapa abre no endereço do cliente'}
                description={
                  selected
                    ? 'O cadastro dele não tem latitude e longitude, por isso o mapa não abre.'
                    : 'Quem não tem latitude e longitude no cadastro aparece como "Sem posição".'
                }
              />
            )}
          </div>

          {selected && (
            <Inline gap={3} wrap className="border-t border-border px-4 py-3 text-xs">
              <a href={`/contacts/${selected.id}`} className="text-primary hover:underline">
                Ver detalhes →
              </a>
              {coords && (
                <a
                  href={`https://www.openstreetmap.org/?mlat=${coords.lat}&mlon=${coords.lon}#map=16/${coords.lat}/${coords.lon}`}
                  target="_blank"
                  rel="noreferrer"
                  className="text-primary hover:underline"
                >
                  Abrir no mapa completo →
                </a>
              )}
              {selected.mobile && <span className="text-muted-foreground">{selected.mobile}</span>}
            </Inline>
          )}
        </section>
      </div>
    </>
  );
}

ClienteMap.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
