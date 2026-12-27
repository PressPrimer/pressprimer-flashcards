"""Builds the illustrated themes: python3 src/themes/build.py

Writes assets/css/themes/papercut.css and riso.css. Their artwork is SVG
drawn by this script; edit the shapes and colors here, not in the output.
"""
import math,pathlib,random,urllib.parse
def uri(s): return 'url("data:image/svg+xml,'+urllib.parse.quote(s,safe=" =:/'(),;")+'")'
out=[]
# ---------- Papercut ----------
def wave(y,amp,n,ph,W=800,H=600):
    st=W/n; d=f'M0 {y+amp*math.sin(ph):.0f}'
    for i in range(n):
        x0=i*st;x1=x0+st;y0=y+amp*math.sin(ph+i*1.9);y1=y+amp*math.sin(ph+(i+1)*1.9)
        d+=f'C{x0+st*.45:.0f} {y0:.0f} {x1-st*.45:.0f} {y1:.0f} {x1:.0f} {y1:.0f}'
    return d+f'V{H}H0Z'
def peaks(y,h,n,seed,W=800,H=600):
    r=random.Random(seed); d=f'M0 {y}'; st=W/n
    for i in range(n): d+=f'L{(i+.5)*st:.0f} {y-h*(.6+.4*r.random()):.0f}L{(i+1)*st:.0f} {y+r.randint(-12,12)}'
    return d+f'V{H}H0Z'
def paper(d,c): return f"<path d='{d}' fill='#000' opacity='.16' transform='translate(0 -7)'/><path d='{d}' fill='#000' opacity='.1' transform='translate(0 -3)'/><path d='{d}' fill='{c}'/>"
def scene(rings,cx,cy,layers,extra=''):
    s="<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 800 600' preserveAspectRatio='xMidYMax slice'>"
    s+=f"<rect width='800' height='600' fill='{rings[0]}'/>"
    for i,c in enumerate(rings[1:]):
        r=430-i*105; s+=f"<circle cx='{cx}' cy='{cy+6}' r='{r+3}' opacity='.13'/><circle cx='{cx}' cy='{cy}' r='{r}' fill='{c}'/>"
    return s+extra+''.join(paper(*l) for l in layers)+'</svg>'
stars=''.join(f"<path d='M{x} {y-7}l2 5 5 2-5 2-2 5-2-5-5-2 5-2z' fill='#ffe9a8'/>" for x,y in[(90,80),(210,160),(330,60),(120,260),(720,250),(480,110),(40,170)])
P=[
 dict(sc=scene(['#f2604d','#f77f5b','#fba36c','#ffc987','#fff0c9'],600,190,[(wave(400,34,4,.4),'#c23a55'),(wave(455,30,5,2.1),'#8f2650'),(wave(520,24,4,4),'#5c1846')]),ac='#a8274c',pop='#ffd079',dk='#6d1236',cs=['#ffc987','#f2604d','#a8274c']),
 dict(sc=scene(['#0f8f9c','#27a9ae','#58c3bd','#97dccd','#fdf6d8'],190,170,[(wave(395,22,7,0),'#0b7285'),(wave(450,24,6,1.4),'#0a5570'),(wave(515,22,7,3),'#083b57')]),ac='#0a6076',pop='#ffd86e',dk='#063a4b',cs=['#97dccd','#27a9ae','#0a6076']),
 dict(sc=scene(['#f4b63f','#f8c65c','#fbd67f','#fde7a9','#ffffff'],420,170,[(peaks(420,190,5,3),'#4f9a5b'),(peaks(480,150,7,8),'#2d7550'),(wave(530,16,4,1),'#174d3c')]),ac='#1f6647',pop='#ffd257',dk='#0e3d2a',cs=['#fbd67f','#4f9a5b','#1f6647']),
 dict(sc=scene(['#2b2468','#3a3080','#4c3e98','#6553b0','#ffe9a8'],620,160,[(peaks(410,170,4,5),'#5a3a94'),(peaks(470,120,6,2),'#3d2673'),(wave(525,22,4,2),'#231650')],stars),ac='#4a3199',pop='#ffdf8a',dk='#28165f',cs=['#b9a7f0','#6553b0','#4a3199']),
]
def strip(cs,flip=0):
    s="<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 800 160' preserveAspectRatio='none'>"
    for i,c in enumerate(cs): s+=paper(wave(62+i*32,18-3*i,4+i,flip+i*1.7,800,190),c)
    return s+'</svg>'
out.append('''
/* PAPERCUT: layered cut paper. The scene changes from card to card. */
[data-theme="papercut"] {
	--text: #2a1f33; --muted: #5f5468; --line: #e4dde2; --card: #fffdfa; --stack: #efe8e4; --button: #fffdfa;
	--card-border: 0 solid transparent; --card-radius: 22px; --radius: 16px; --space: clamp(16px, 5cqi, 44px);
	--card-shadow: 0 2px 0 rgba(0,0,0,.12), 0 10px 18px -4px rgba(20,5,30,.38);
	--card-font: "PressPrimer Flashcards Fredoka", ui-rounded, sans-serif; --card-weight: 600; --focus: #fff;
	font-family: "PressPrimer Flashcards Fredoka", ui-rounded, sans-serif;
}
[data-theme="papercut"] .surface { background: var(--scene) center bottom / cover; border-radius: 28px; overflow: hidden; }
[data-theme="papercut"] .side { background: var(--strip) center bottom -2px / 100% 27% no-repeat, var(--card); }
[data-theme="papercut"] .back.side { background: var(--strip2) center bottom -2px / 100% 15% no-repeat, var(--card); }
[data-theme="papercut"] .front .scroll { padding-block-end: 24%; }
[data-theme="papercut"] .back .scroll { padding-block-end: 13%; }
[data-theme="papercut"] .side:focus-visible { outline-offset: -8px; outline-color: var(--accent); }
[data-theme="papercut"] .place { color: #fff; background: #2a1f33; padding: 5px 12px; border-radius: 99px; font-weight: 500; }
[data-theme="papercut"] .track { block-size: 14px; background: rgba(25,10,35,.35); box-shadow: inset 0 2px 3px rgba(0,0,0,.3); }
[data-theme="papercut"] .track i { background: #fffdfa; }
[data-theme="papercut"] button { border-color: transparent; box-shadow: 0 5px 0 var(--edge, #cfc4c9), 0 9px 12px -2px rgba(20,5,30,.35); }
[data-theme="papercut"] button:active { transform: translateY(5px); box-shadow: 0 0 0 var(--edge, #cfc4c9); }
[data-theme="papercut"] .primary { --edge: color-mix(in srgb, var(--pop), #7a3b00 38%); background: var(--deck-accent, var(--pop)); color: var(--deck-on-accent, #2a1f33); font-size: 18px; }
[data-theme="papercut"] .rating { --edge: color-mix(in srgb, var(--tone), #000 38%); border: 0; background: var(--tone); color: #fff; font-size: 17px; }
[data-theme="papercut"] .rating span { color: #fff; }
[data-theme="papercut"] :is(.start, .finish, .my-decks) { --focus: var(--text); background: var(--strip) center bottom -2px / 100% 90px no-repeat, var(--card); padding-block-end: 124px; }
''')
for i,p in enumerate(P):
    out.append(f'''[data-theme="papercut"][data-tint="{i}"] {{ --accent: {p['ac']}; --deep: {p['dk']}; --pop: {p['pop']}; --scene: {uri(p['sc'])}; --strip: {uri(strip(p['cs']))}; --strip2: {uri(strip(p['cs'][1:],2))}; }}\n''')
papercut=''.join(out); out=[]
# ---------- Riso ----------
def dots(x0,y0,w,h,fn,c,st=15):
    d=''
    row=0; y=y0
    while y<y0+h:
        x=x0+(st/2 if row%2 else 0)
        while x<x0+w:
            r=fn((x-x0)/w,(y-y0)/h)*st*.66
            if r>.9: d+=f'M{x-r:.0f} {y:.0f}a{r:.1f} {r:.1f} 0 1 0 {2*r:.1f} 0a{r:.1f} {r:.1f} 0 1 0 {-2*r:.1f} 0'
            x+=st
        y+=st*.8; row+=1
    return f"<path d='{d}' fill='{c}'/>"
B='#2f3bd0';K='#ff5a86';Y='#ffc91f'
def svg(b,anchors=None):
    """Ink layers split by |. With anchors (one per layer), moves each layer to its corner of a tall card."""
    size='720 440'; move=[(0,0)]*9
    if anchors: size='420 700'; move=[(-300 if 'R' in a else 0,260 if 'B' in a else 0) for a in anchors.split()]
    return f"<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 {size}' preserveAspectRatio='xMidYMid slice'>"+''.join(f"<g style='mix-blend-mode:multiply' transform='translate({x} {y})'>{l}</g>" for l,(x,y) in zip(b.split('|'),move))+'</svg>'
R=[
 (f"<circle cx='668' cy='58' r='150' fill='{K}'/>|"+dots(430,-20,300,250,lambda u,v:max(0,u*.95-v*.55),B)+f"|<circle cx='30' cy='440' r='120' fill='{Y}'/>|"+dots(-10,340,240,110,lambda u,v:max(0,.95-u*1.1),K)),
 (''.join(f"<circle cx='0' cy='0' r='{r}' fill='none' stroke='{K}' stroke-width='26'/>" for r in(60,115,170))+"|"+''.join(f"<circle cx='44' cy='8' r='{r}' fill='none' stroke='{B}' stroke-width='8'/>" for r in(88,143))+f"|<path d='M720 440H470L720 250Z' fill='{Y}'/>|"+dots(520,320,210,130,lambda u,v:max(0,u*.9),K)),
 (f"<path d='M720 0V190L560 0Z' fill='{B}'/>|<path d='M640 -20V150L480 -20Z' fill='{K}'/>|"+f"<rect x='-20' y='352' width='330' height='30' fill='{Y}'/><rect x='-20' y='404' width='230' height='50' fill='{K}'/>|"+dots(-10,345,190,110,lambda u,v:max(0,.8-u*.8),B)),
 (f"<path d='M-20 60q45-70 90 0t90 0 90 0' fill='none' stroke='{K}' stroke-width='30'/>|<path d='M-20 78q45-70 90 0t90 0 90 0' fill='none' stroke='{Y}' stroke-width='16'/>|<circle cx='690' cy='430' r='112' fill='{K}'/>|<circle cx='590' cy='456' r='72' fill='{Y}'/>|"+dots(570,330,160,120,lambda u,v:max(0,v*.9),B)),
]
Rb="<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 720 440' preserveAspectRatio='xMidYMid slice'>"+dots(-10,362,750,90,lambda u,v:max(0,v*1.02),K,18)+f"<circle cx='690' cy='20' r='74' fill='{Y}'/></svg>"
out.append(f'''
/* RISO: three-ink print. Inks overlap and mix, dots are real halftones. */
[data-theme="riso"] {{
	--accent: {B}; --on-accent: #fff; --text: #1b2280; --muted: #474d96; --line: #c5cbe6; --page: #dfe5f1; --room: #dfe5f1; --space: clamp(14px, 4cqi, 32px);
	--card: #f8faf7; --button: #f8faf7; --stack: {K}; --card-border: 0 solid transparent; --card-radius: 4px; --radius: 4px;
	--card-shadow: 0 1px 0 rgba(27,34,128,.25), 0 12px 24px -14px rgba(27,34,128,.6);
	--card-font: "PressPrimer Flashcards Bricolage", sans-serif; --card-weight: 800; --again: #c4164a; --hard: #8f5200; --good: #0d6f55; --easy: {B};
	font-family: "PressPrimer Flashcards Bricolage", sans-serif;
}}
[data-theme="riso"] .surface {{ border-radius: 6px; }}
[data-theme="riso"] :is(.front.side, .start, .finish, .my-decks) {{ background: var(--print) center / cover, var(--card); }}
[data-theme="riso"] .back.side {{ background: {uri(Rb)} center / cover, var(--deck-accent, {B}); --card-text: var(--deck-on-accent, #fff); --card-muted: var(--deck-on-accent, #fff); }}
[data-theme="riso"] .back .scroll {{ margin-block-end: 19%; padding-block-end: 8px; }}
[data-theme="riso"] .stage::before {{ background: {Y}; }}
[data-theme="riso"] [data-size="short"] .content {{ font-size: clamp(34px, 9.5cqi, 66px); line-height: .98; letter-spacing: -.02em; }}
[data-theme="riso"] .front [data-size="short"] .content, [data-theme="riso"] .front[data-size="short"] .content {{ text-shadow: .045em .04em 0 rgba(255,90,134,.75); }}
[data-theme="riso"] h2 {{ font-size: clamp(28px, 7cqi, 46px); font-weight: 800; line-height: 1; letter-spacing: -.02em; }}
[data-theme="riso"] .front .side-label {{ align-self: start; margin-block-start: 16px; margin-inline-start: 18px; padding: 3px 9px; background: #f8faf7; color: #1b2280; }}
[data-theme="riso"] .start .ring-box, [data-theme="riso"] .finish .ring-box {{ padding: 12px; border-radius: 4px; background: #f8faf7; }}
[data-theme="riso"] .track {{ block-size: 12px; border-radius: 0; background: radial-gradient(circle, var(--accent) 1.6px, #0000 2px) 0 0 / 7px 6px; }}
[data-theme="riso"] .track i {{ border-radius: 0; }}
[data-theme="riso"] .rating {{ border: 0; border-block-end: 0; background: var(--tone); color: #fff; }}
[data-theme="riso"] .rating span {{ color: #fff; }}
[data-theme="riso"] .primary {{ font-size: 18px; }}
''')
CORNERS=['TR TR BL BL','TL TL BR BR','TR TR BL BL','TL TL BR BR BR']
for i,r in enumerate(R): out.append(f'[data-theme="riso"][data-tint="{i}"] {{ --print: {uri(svg(r))}; --print-tall: {uri(svg(r,CORNERS[i]))}; }}\n')
out.append('''@container (max-width: 600px) {
	[data-theme="riso"][data-full] .front.side, [data-theme="riso"] :is(.start, .finish) { background: var(--print-tall) center / cover, var(--card); }
}
''')

target=pathlib.Path(__file__).resolve().parents[2]/'assets/css/themes'
note='/* Generated by src/themes/build.py. Edit that file, not this one. */\n'
for name,css in(('papercut',papercut),('riso',''.join(out))): (target/f'{name}.css').write_text(note+css.strip()+'\n')
