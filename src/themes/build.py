"""Builds the Riso print theme: python3 src/themes/build.py

Writes assets/css/themes/riso.css. Its artwork is SVG drawn by this script;
edit the shapes and colors here, not in the output. The other stylesheets in
that folder are written by hand.
"""
import pathlib,urllib.parse
def uri(s): return 'url("data:image/svg+xml,'+urllib.parse.quote(s,safe=" =:/'(),;")+'")'
out=[]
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
(target/'riso.css').write_text(note+''.join(out).strip()+'\n')
