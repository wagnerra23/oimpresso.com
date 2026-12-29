// Icon set — outline 1.6px stroke, 16/14px, lucide-flavored but hand-rolled.
// A3 (2026-09-10): `...rest` + `aria-hidden` default. Antes o componente descartava toda prop
// não-listada, então `aria-hidden` passado por chamada sumia e nenhuma tela conseguia corrigir
// o glyph anônimo item a item. Todo ícone daqui é decorativo por padrão (as linhas têm rótulo
// de texto ao lado); quem precisar de ícone COM nome passa `aria-hidden={false}` + `role="img"`
// + `aria-label`, e a prop agora chega.
const Icon = ({ d, size = 16, stroke = 1.6, className = "ic", style, ...rest }) => (
  <svg className={className} width={size} height={size} viewBox="0 0 24 24"
       fill="none" stroke="currentColor" strokeWidth={stroke}
       strokeLinecap="round" strokeLinejoin="round" style={style}
       aria-hidden="true" focusable="false" {...rest}>
    {d}
  </svg>
);

const I = {
  chat:    (p) => <Icon {...p} d={<><path d="M21 12a8 8 0 0 1-11.7 7.1L4 21l1.9-5.3A8 8 0 1 1 21 12Z"/></>}/>,
  orders:  (p) => <Icon {...p} d={<><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/></>}/>,
  clients: (p) => <Icon {...p} d={<><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><circle cx="17" cy="9" r="2.6"/><path d="M21 19c0-2.5-1.7-4.5-4-5"/></>}/>,
  users:   (p) => <Icon {...p} d={<><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><circle cx="17" cy="9" r="2.6"/><path d="M21 19c0-2.5-1.7-4.5-4-5"/></>}/>,
  product: (p) => <Icon {...p} d={<><path d="M12 3 4 7v10l8 4 8-4V7l-8-4Z"/><path d="m4 7 8 4 8-4M12 11v10"/></>}/>,
  quote:   (p) => <Icon {...p} d={<><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z"/><path d="M14 3v5h5"/><path d="M9 14h6M9 17h4"/></>}/>,
  print:   (p) => <Icon {...p} d={<><path d="M6 9V3h12v6"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7" rx="1"/></>}/>,
  clock:   (p) => <Icon {...p} d={<><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></>}/>,
  scissor: (p) => <Icon {...p} d={<><circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="m20 4-12 12M14 14l6 6M8 8l4 4"/></>}/>,
  truck:   (p) => <Icon {...p} d={<><path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7.5" cy="18" r="1.8"/><circle cx="17.5" cy="18" r="1.8"/></>}/>,
  chart:   (p) => <Icon {...p} d={<><path d="M4 19V5M4 19h16"/><path d="M8 15v-4M12 15V9M16 15v-7"/></>}/>,
  cash:    (p) => <Icon {...p} d={<><rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.6"/><path d="M6 10v4M18 10v4"/></>}/>,
  folder:  (p) => <Icon {...p} d={<><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/></>}/>,
  cog:     (p) => <Icon {...p} d={<><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9c.3.7 1 1 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/></>}/>,
  shield:  (p) => <Icon {...p} d={<><path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></>}/>,
  search:  (p) => <Icon {...p} d={<><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></>}/>,
  plus:    (p) => <Icon {...p} d={<><path d="M12 5v14M5 12h14"/></>}/>,
  pencil:  (p) => <Icon {...p} d={<><path d="M16.9 3.6a2.1 2.1 0 0 1 3 3L8 18.5 3 20l1.5-5L16.9 3.6Z"/></>}/>,
  chev:    (p) => <Icon {...p} d={<><path d="m6 9 6 6 6-6"/></>}/>,
  chevR:   (p) => <Icon {...p} d={<><path d="m9 6 6 6-6 6"/></>}/>,
  chevUd:  (p) => <Icon {...p} d={<><path d="m7 9 5-5 5 5M7 15l5 5 5-5"/></>}/>,
  check:   (p) => <Icon {...p} d={<><path d="m5 12 5 5L20 7"/></>}/>,
  paperclip:(p)=> <Icon {...p} d={<><path d="m21 11-9 9a5.5 5.5 0 1 1-7.8-7.8L13 3.4a3.7 3.7 0 1 1 5.2 5.2l-9 9a1.8 1.8 0 1 1-2.6-2.6L14.5 7"/></>}/>,
  smile:   (p) => <Icon {...p} d={<><circle cx="12" cy="12" r="9"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><path d="M9 9h.01M15 9h.01"/></>}/>,
  send:    (p) => <Icon {...p} d={<><path d="m22 2-7 20-4-9-9-4 20-7Z"/><path d="m22 2-11 11"/></>}/>,
  phone:   (p) => <Icon {...p} d={<><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.7a2 2 0 0 1-.5 2.1l-1.3 1.3a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.5c.9.3 1.8.5 2.7.6a2 2 0 0 1 1.7 2Z"/></>}/>,
  info:    (p) => <Icon {...p} d={<><circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/></>}/>,
  more:    (p) => <Icon {...p} d={<><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></>}/>,
  moreV:   (p) => <Icon {...p} d={<><circle cx="12" cy="12" r="1"/><circle cx="12" cy="5" r="1"/><circle cx="12" cy="19" r="1"/></>}/>,
  star:    (p) => <Icon {...p} d={<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>}/>,
  starFill:(p) => <Icon {...p} fill="currentColor" d={<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>}/>,
  mapPin:  (p) => <Icon {...p} d={<><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></>}/>,
  tag:     (p) => <Icon {...p} d={<><path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></>}/>,
  chevDown:(p) => <Icon {...p} d={<polyline points="6 9 12 15 18 9"/>}/>,
  bell:    (p) => <Icon {...p} d={<><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a2 2 0 0 0 3.4 0"/></>}/>,
  moon:    (p) => <Icon {...p} d={<><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/></>}/>,
  palette: (p) => <Icon {...p} d={<><circle cx="13.5" cy="6.5" r=".5"/><circle cx="17.5" cy="10.5" r=".5"/><circle cx="8.5" cy="7.5" r=".5"/><circle cx="6.5" cy="12.5" r=".5"/><path d="M12 2a10 10 0 0 0 0 20 2 2 0 0 0 2-2v-1a2 2 0 0 1 2-2h1a4 4 0 0 0 4-4 10 10 0 0 0-9-11Z"/></>}/>,
  user:    (p) => <Icon {...p} d={<><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8"/></>}/>,
  keyboard:(p) => <Icon {...p} d={<><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M6 14h12"/></>}/>,
  help:    (p) => <Icon {...p} d={<><circle cx="12" cy="12" r="9"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/></>}/>,
  exit:    (p) => <Icon {...p} d={<><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></>}/>,
  pin:     (p) => <Icon {...p} d={<><path d="M12 17v5M9 3h6l-1 5 4 4H6l4-4-1-5Z"/></>}/>,
  inbox:   (p) => <Icon {...p} d={<><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5h13l3.5 7v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-6L5.5 5Z"/></>}/>,
  hash:    (p) => <Icon {...p} d={<><path d="M4 9h16M4 15h16M10 3 8 21M16 3l-2 18"/></>}/>,
  close:   (p) => <Icon {...p} d={<><path d="M18 6 6 18M6 6l12 12"/></>}/>,
  filter:  (p) => <Icon {...p} d={<><path d="M3 5h18l-7 9v6l-4-2v-4L3 5Z"/></>}/>,
  grid:    (p) => <Icon {...p} d={<><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></>}/>,
  list:    (p) => <Icon {...p} d={<><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></>}/>,
  message: (p) => <Icon {...p} d={<><path d="M21 12a8 8 0 0 1-11.7 7.1L4 21l1.9-5.3A8 8 0 1 1 21 12Z"/></>}/>,
  x:       (p) => <Icon {...p} d={<><path d="M18 6 6 18M6 6l12 12"/></>}/>,
  printer: (p) => <Icon {...p} d={<><path d="M6 9V3h12v6"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7" rx="1"/></>}/>,
  upload:  (p) => <Icon {...p} d={<><path d="M12 3v13"/><path d="m7 8 5-5 5 5"/><path d="M5 21h14"/></>}/>,
  // ── adicionais para módulos
  megaphone:(p)=> <Icon {...p} d={<><path d="M3 11v2a2 2 0 0 0 2 2h2l4 4V5L7 9H5a2 2 0 0 0-2 2Z"/><path d="M16 8a5 5 0 0 1 0 8M19 5a9 9 0 0 1 0 14"/></>}/>,
  rocket:  (p) => <Icon {...p} d={<><path d="M5 19c-1 0-2 1-2 2 1 0 2-1 2-2Z"/><path d="M12 4c4 0 8 4 8 8l-3 1-5 5-1 3c-4 0-8-4-8-8l3-1 5-5 1-3Z"/><circle cx="14" cy="10" r="1.6"/></>}/>,
  wa:      (p) => <Icon {...p} d={<><path d="M21 12a9 9 0 0 1-13.5 7.8L3 21l1.3-4.5A9 9 0 1 1 21 12Z"/><path d="M8.5 9c0 4 3 6.5 6.5 6.5l1-2-2-1-1.2.8c-1.5-.6-2.4-1.6-3-3.1l.8-1.2-1-2-2 .8Z"/></>}/>,
  doc:     (p) => <Icon {...p} d={<><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z"/><path d="M14 3v5h5"/></>}/>,
  receipt: (p) => <Icon {...p} d={<><path d="M5 21V4a1 1 0 0 1 1.5-.9L9 4l2-1 2 1 2-1 2 1 2.5-.9A1 1 0 0 1 21 4v17l-2-1-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M9 8h8M9 12h8M9 16h5"/></>}/>,
  refresh: (p) => <Icon {...p} d={<><path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-15 6.7L3 16"/><path d="M3 21v-5h5"/></>}/>,
  archive: (p) => <Icon {...p} d={<><rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v11a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/></>}/>,
  audit:   (p) => <Icon {...p} d={<><path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6l-8-3Z"/><path d="M9 11h6M9 14h4"/></>}/>,
  heartPulse: (p) => <Icon {...p} d={<><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/><path d="M3.22 12H9.5l.5-1 2 4.5 2-7 1.5 3.5h5.27"/></>}/>,
  scale:   (p) => <Icon {...p} d={<><path d="M12 3v18M5 8h14"/><path d="m5 8-3 6a3 3 0 0 0 6 0L5 8Zm14 0-3 6a3 3 0 0 0 6 0l-3-6Z"/></>}/>,
  book:    (p) => <Icon {...p} d={<><path d="M4 5a2 2 0 0 1 2-2h13v18H6a2 2 0 0 1-2-2V5Z"/><path d="M4 5v14a2 2 0 0 0 2 2"/><path d="M9 7h6M9 11h6"/></>}/>,
  sheet:   (p) => <Icon {...p} d={<><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18M15 3v18"/></>}/>,
  wrench:  (p) => <Icon {...p} d={<><path d="M14.7 6.3a4 4 0 0 1 5 5l-3-3-3 3-2-2 3-3ZM3 21l8-8M11 13l3 3"/></>}/>,
  car:     (p) => <Icon {...p} d={<><path d="M5 16h14l-1.5-5a2 2 0 0 0-2-1.5h-7a2 2 0 0 0-2 1.5L5 16Z"/><circle cx="8" cy="18" r="1.6"/><circle cx="16" cy="18" r="1.6"/><path d="M5 16v2M19 16v2"/></>}/>,
  shirt:   (p) => <Icon {...p} d={<><path d="M8 3 4 6l2 4 2-1v12h8V9l2 1 2-4-4-3-2 2a2 2 0 0 1-4 0L8 3Z"/></>}/>,
  factory: (p) => <Icon {...p} d={<><path d="M3 21V11l5 3V11l5 3V11l5 3V8a2 2 0 0 1 2-2"/><path d="M3 21h18"/><path d="M8 17v2M12 17v2M16 17v2"/></>}/>,
  plug:    (p) => <Icon {...p} d={<><path d="M9 3v6M15 3v6"/><path d="M7 9h10v3a5 5 0 0 1-10 0V9Z"/><path d="M12 17v4"/></>}/>,
  bot:     (p) => <Icon {...p} d={<><rect x="4" y="8" width="16" height="12" rx="2"/><circle cx="9" cy="14" r="1"/><circle cx="15" cy="14" r="1"/><path d="M12 4v4M9 4h6"/></>}/>,
  calc:    (p) => <Icon {...p} d={<><rect x="4" y="3" width="16" height="18" rx="2"/><rect x="7" y="6" width="10" height="3" rx="0.5"/><path d="M8 13h.01M12 13h.01M16 13h.01M8 17h.01M12 17h.01M16 17h.01"/></>}/>,
  briefcase:(p)=> <Icon {...p} d={<><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/></>}/>,
  globe:   (p) => <Icon {...p} d={<><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></>}/>,
  map:     (p) => <Icon {...p} d={<><path d="m3 6 6-2 6 2 6-2v14l-6 2-6-2-6 2V6Z"/><path d="M9 4v16M15 6v16"/></>}/>,
  copy:    (p) => <Icon {...p} d={<><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></>}/>,
  alert:   (p) => <Icon {...p} d={<><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/></>}/>,
  percent: (p) => <Icon {...p} d={<><path d="M19 5 5 19"/><circle cx="7.5" cy="7.5" r="2.5"/><circle cx="16.5" cy="16.5" r="2.5"/></>}/>,
  note:    (p) => <Icon {...p} d={<><path d="M16.9 3.6a2.1 2.1 0 0 1 3 3L11 15.5 7 17l1.5-4 8.4-9.4Z"/><path d="M4 21h10"/></>}/>,
  sort:    (p) => <Icon {...p} d={<><path d="M7 4v16M7 20l-3-3M7 4l3 3"/><path d="M17 20V4M17 4l3 3M17 20l-3-3"/></>}/>,
  lock:    (p) => <Icon {...p} d={<><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></>}/>,
  layers:  (p) => <Icon {...p} d={<><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 13 9 5 9-5M3 18l9 5 9-5"/></>}/>,
};

window.I = I;
