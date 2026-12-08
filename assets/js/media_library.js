/**
 * Education Media Library - KK Guru Whiteboard
 * Free, built-in educational illustrations (inline SVG -> data URI, no internet needed)
 * plus quick links to the built-in 3D Model Viewer.
 *
 * Categories: Science, Social & History, Geography, Mathematics
 * Usage: openMediaLibrary() opens a Bootstrap modal; clicking an image inserts
 *        it into the whiteboard canvas via insertImageFromData().
 */

const MEDIA_LIBRARY = [
    {
        category: 'Science',
        color: 'primary',
        items: [
            {
                title: 'Water Cycle',
                desc: 'Evaporation, condensation & rain',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#eaf6ff"/>
<circle cx="60" cy="50" r="28" fill="#f6b93b"/><g stroke="#f6b93b" stroke-width="4"><line x1="60" y1="8" x2="60" y2="0"/><line x1="60" y1="100" x2="60" y2="92"/><line x1="18" y1="50" x2="10" y2="50"/><line x1="102" y1="50" x2="110" y2="50"/></g>
<ellipse cx="220" cy="45" rx="70" ry="26" fill="#ffffff" stroke="#9db9cc" stroke-width="3"/>
<ellipse cx="170" cy="58" rx="45" ry="18" fill="#ffffff" stroke="#9db9cc" stroke-width="3"/>
<path d="M210 75 L205 95 M240 75 L235 95 M270 75 L265 95 M300 75 L295 95" stroke="#4aa3df" stroke-width="4" stroke-linecap="round"/>
<rect y="205" width="400" height="55" fill="#3d7ea6"/>
<path d="M70 200 Q60 150 65 110" fill="none" stroke="#f39c12" stroke-width="5" marker-end="url(#a1)"/>
<defs><marker id="a1" markerWidth="8" markerHeight="8" refX="4" refY="4" orient="auto"><path d="M0 0 L8 4 L0 8 z" fill="#f39c12"/></marker></defs>
<path d="M320 200 Q330 150 322 100" fill="none" stroke="#f39c12" stroke-width="5" marker-end="url(#a1)"/>
<path d="M140 60 Q200 20 262 60" fill="none" stroke="#8395a7" stroke-width="4" stroke-dasharray="8 6"/>
<text x="30" y="240" fill="#fff" font-family="Arial" font-size="16" font-weight="bold">Water body</text>
<text x="150" y="125" fill="#636e72" font-family="Arial" font-size="13">Evaporation</text>
<text x="300" y="130" fill="#636e72" font-family="Arial" font-size="13">Evaporation</text>
<text x="150" y="18" fill="#636e72" font-family="Arial" font-size="13">Condensation</text></svg>`
            },
            {
                title: 'Volcano',
                desc: 'Eruption cross-section',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#fdebd0"/>
<path d="M40 230 L170 90 L200 120 L235 75 L360 230 z" fill="#8d6e63"/>
<path d="M170 90 L200 120 L235 75 L215 60 L185 68 z" fill="#5d4037"/>
<path d="M195 62 Q200 20 185 5 M220 58 Q235 30 260 20 M205 60 Q210 40 215 30" stroke="#e74c3c" stroke-width="8" fill="none" stroke-linecap="round"/>
<circle cx="182" cy="6" r="9" fill="#e74c3c"/><circle cx="262" cy="18" r="9" fill="#e74c3c"/><circle cx="216" cy="28" r="7" fill="#f39c12"/>
<path d="M205 62 L205 230" stroke="#e74c3c" stroke-width="6" stroke-dasharray="10 6"/>
<text x="20" y="250" fill="#6d4c41" font-family="Arial" font-size="15" font-weight="bold">Magma chamber</text></svg>`
            },
            {
                title: 'Atom Structure',
                desc: 'Nucleus, protons & electrons',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#fff8e1"/>
<g fill="none" stroke="#5e35b1" stroke-width="3">
<ellipse cx="200" cy="130" rx="120" ry="45"/>
<ellipse cx="200" cy="130" rx="120" ry="45" transform="rotate(60 200 130)"/>
<ellipse cx="200" cy="130" rx="120" ry="45" transform="rotate(-60 200 130)"/></g>
<circle cx="200" cy="130" r="26" fill="#e53935"/>
<circle cx="188" cy="124" r="7" fill="#b71c1c"/><circle cx="212" cy="124" r="7" fill="#ffd600"/><circle cx="200" cy="142" r="7" fill="#b71c1c"/>
<circle cx="320" cy="130" r="9" fill="#1e88e5"/><circle cx="140" cy="176" r="9" fill="#1e88e5"/><circle cx="200" cy="37" r="9" fill="#1e88e5"/>
<text x="338" y="135" font-family="Arial" font-size="14" fill="#1565c0" font-weight="bold">e-</text>
<text x="152" y="196" font-family="Arial" font-size="14" fill="#1565c0" font-weight="bold">e-</text>
<text x="212" y="34" font-family="Arial" font-size="14" fill="#1565c0" font-weight="bold">e-</text>
<text x="160" y="172" font-family="Arial" font-size="13" fill="#b71c1c">Nucleus: p+ / n</text></svg>`
            },
            {
                title: 'DNA Double Helix',
                desc: 'Biology — genetic structure',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#e8f5e9"/>
<path d="M140 10 Q230 70 140 130 Q230 190 140 250" stroke="#2e7d32" stroke-width="6" fill="none"/>
<path d="M260 10 Q170 70 260 130 Q170 190 260 250" stroke="#1565c0" stroke-width="6" fill="none"/>
<g stroke="#ef6c00" stroke-width="5">
<line x1="148" y1="40" x2="252" y2="40"/><line x1="200" y1="70" x2="200" y2="70"/>
<line x1="148" y1="100" x2="252" y2="100"/><line x1="200" y1="160" x2="200" y2="160"/>
<line x1="148" y1="220" x2="252" y2="220"/><line x1="160" y1="130" x2="240" y2="130"/></g>
<g fill="#8bc34a"><circle cx="200" cy="70" r="6"/><circle cx="200" cy="160" r="6"/></g>
<text x="290" y="60" font-family="Arial" font-size="14" fill="#1565c0" font-weight="bold">Sugar backbone</text>
<text x="268" y="132" font-family="Arial" font-size="14" fill="#ef6c00" font-weight="bold">Base pairs</text></svg>`
            },
            {
                title: 'Photosynthesis',
                desc: 'Leaf, sunlight, inputs & outputs',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#f1f8e9"/>
<circle cx="60" cy="55" r="30" fill="#fbc02d"/><g stroke="#fbc02d" stroke-width="4"><line x1="60" y1="12" x2="60" y2="2"/><line x1="17" y1="55" x2="7" y2="55"/><line x1="103" y1="55" x2="113" y2="55"/><line x1="32" y1="27" x2="25" y2="20"/><line x1="88" y1="27" x2="95" y2="20"/></g>
<path d="M200 200 Q120 170 150 90 Q240 60 280 120 Q300 170 200 200 z" fill="#43a047" stroke="#2e7d32" stroke-width="4"/>
<line x1="200" y1="200" x2="195" y2="110" stroke="#2e7d32" stroke-width="4"/>
<path d="M110 210 Q120 240 160 245" stroke="#8d6e63" stroke-width="5" fill="none"/>
<text x="150" y="140" fill="#1b5e20" font-family="Arial" font-size="13" font-weight="bold">Leaf</text>
<text x="20" y="110" fill="#f57f17" font-family="Arial" font-size="13" font-weight="bold">Sunlight</text>
<text x="250" y="105" fill="#0277bd" font-family="Arial" font-size="12">CO2 + H2O</text>
<text x="250" y="185" fill="#ef6c00" font-family="Arial" font-size="12">O2 + Glucose</text></svg>`
            }
        ]
    },
    {
        category: 'Social & History',
        color: 'warning',
        items: [
            {
                title: 'Pyramids of Egypt',
                desc: 'Ancient Egypt — Pharaohs era',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#ffe0b2"/>
<circle cx="330" cy="55" r="26" fill="#fb8c00"/>
<path d="M30 230 L140 80 L250 230 z" fill="#d7a24a" stroke="#a1722a" stroke-width="3"/>
<path d="M200 230 L285 115 L370 230 z" fill="#c08f3c" stroke="#8f6522" stroke-width="3"/>
<g stroke="#a1722a" stroke-width="1.5" opacity="0.6">
<line x1="105" y1="130" x2="175" y2="130"/><line x1="85" y1="170" x2="195" y2="170"/><line x1="65" y1="210" x2="215" y2="210"/>
<line x1="250" y1="165" x2="320" y2="165"/><line x1="230" y1="205" x2="340" y2="205"/></g>
<rect y="230" width="400" height="30" fill="#e6c07b"/>
<text x="150" y="252" fill="#6d4c41" font-family="Arial" font-size="14" font-weight="bold">Giza, Egypt — c. 2560 BC</text></svg>`
            },
            {
                title: 'Medieval Castle',
                desc: 'Kingdoms & fortifications',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#e3f2fd"/>
<rect x="60" y="120" width="280" height="100" fill="#90a4ae" stroke="#546e7a" stroke-width="3"/>
<g fill="#78909c" stroke="#546e7a" stroke-width="3">
<rect x="60" y="70" width="40" height="150"/><rect x="300" y="70" width="40" height="150"/><rect x="170" y="50" width="60" height="170"/></g>
<path d="M60 70 l10 0 l0 -10 l10 10 l10 -10 l0 10 l10 0 l0 12 l-40 0 z M300 70 l10 0 l0 -10 l10 10 l10 -10 l0 10 l10 0 l0 12 l-40 0 z" fill="#e53935"/>
<path d="M180 50 l8 0 l0 -8 l9 8 l9 -8 l0 8 l8 0 l0 12 l-34 0 z" fill="#e53935"/>
<path d="M180 220 L180 165 Q200 145 220 165 L220 220 z" fill="#4e342e"/>
<g fill="#37474f"><circle cx="80" cy="105" r="5"/><circle cx="320" cy="105" r="5"/><circle cx="185" cy="90" r="5"/><circle cx="215" cy="90" r="5"/></g>
<text x="140" y="252" fill="#37474f" font-family="Arial" font-size="14" font-weight="bold">Fort / Castle structure</text></svg>`
            },
            {
                title: 'Ancient Scroll',
                desc: 'Historical records & inscriptions',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#efebe9"/>
<rect x="90" y="50" width="220" height="160" fill="#f5e6b8" stroke="#c9a86a" stroke-width="3"/>
<rect x="70" y="42" width="26" height="176" rx="13" fill="#d8b26e" stroke="#a9823f" stroke-width="3"/>
<rect x="304" y="42" width="26" height="176" rx="13" fill="#d8b26e" stroke="#a9823f" stroke-width="3"/>
<g stroke="#795548" stroke-width="3" stroke-linecap="round">
<line x1="120" y1="85" x2="280" y2="85"/><line x1="120" y1="110" x2="280" y2="110"/><line x1="120" y1="135" x2="280" y2="135"/><line x1="120" y1="160" x2="240" y2="160"/></g>
<circle cx="200" cy="195" r="10" fill="#c62828"/>
<text x="255" y="200" font-family="Arial" font-size="12" fill="#5d4037">Seal</text></svg>`
            },
            {
                title: 'Ashoka Pillar',
                desc: 'Mauryan Empire — Indian history',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#fbe9e7"/>
<rect x="185" y="60" width="30" height="170" fill="#bf8f5a" stroke="#8d6e4f" stroke-width="3"/>
<rect x="160" y="222" width="80" height="18" fill="#a17848" stroke="#8d6e4f" stroke-width="3"/>
<rect x="168" y="52" width="64" height="14" rx="4" fill="#8d6e4f"/>
<circle cx="200" cy="38" r="16" fill="#fdd835" stroke="#f9a825" stroke-width="3"/>
<g stroke="#c62828" stroke-width="2" fill="none"><path d="M184 38 a16 16 0 0 1 32 0"/><line x1="200" y1="22" x2="200" y2="54"/><line x1="184" y1="38" x2="216" y2="38"/><line x1="189" y1="28" x2="211" y2="48"/><line x1="211" y1="28" x2="189" y2="48"/></g>
<circle cx="200" cy="38" r="2" fill="#37474f"/>
<text x="130" y="120" font-family="Arial" font-size="13" fill="#5d4037" font-weight="bold" transform="rotate(-90 130 120)">Inscriptions</text></svg>`
            }
        ]
    },
    {
        category: 'Geography',
        color: 'success',
        items: [
            {
                title: 'World Map',
                desc: 'Continents overview',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#d5f0ff"/>
<g fill="#43a047" stroke="#2e7d32" stroke-width="2">
<path d="M40 60 Q90 30 130 60 Q120 110 80 120 Q40 100 40 60 z"/>
<path d="M110 130 Q140 110 155 150 Q150 200 125 205 Q105 170 110 130 z"/>
<path d="M180 50 Q260 20 320 55 Q300 90 250 85 Q200 95 180 50 z"/>
<path d="M210 110 Q280 95 300 130 Q290 180 250 185 Q215 160 210 110 z"/>
<path d="M315 150 Q350 140 355 170 Q345 200 320 190 Q305 170 315 150 z"/>
<path d="M300 40 Q345 25 360 45 Q350 70 315 65 Q295 55 300 40 z"/></g>
<line x1="20" y1="130" x2="380" y2="130" stroke="#0277bd" stroke-width="2" stroke-dasharray="10 8"/>
<text x="20" y="125" font-family="Arial" font-size="12" fill="#01579b" font-weight="bold">Equator</text></svg>`
            },
            {
                title: 'Globe',
                desc: 'Earth — latitude & longitude',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#e1f5fe"/>
<circle cx="200" cy="130" r="95" fill="#42a5f5" stroke="#1565c0" stroke-width="4"/>
<g fill="none" stroke="#1565c0" stroke-width="2.5" opacity="0.8">
<circle cx="200" cy="130" r="95"/><ellipse cx="200" cy="130" rx="45" ry="95"/><ellipse cx="200" cy="130" rx="70" ry="95"/>
<line x1="105" y1="130" x2="295" y2="130"/><line x1="110" y1="90" x2="290" y2="90"/><line x1="110" y1="170" x2="290" y2="170"/></g>
<g fill="#66bb6a"><ellipse cx="175" cy="95" rx="30" ry="20"/><ellipse cx="225" cy="160" rx="35" ry="22"/><ellipse cx="255" cy="110" rx="18" ry="12"/></g>
<line x1="200" y1="20" x2="200" y2="35" stroke="#c62828" stroke-width="3"/><text x="210" y="32" font-family="Arial" font-size="12" fill="#c62828" font-weight="bold">N</text></svg>`
            },
            {
                title: 'Mountain & River',
                desc: 'Landforms & water bodies',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#e0f7fa"/>
<path d="M20 200 L110 60 L180 200 z" fill="#78909c" stroke="#546e7a" stroke-width="3"/>
<path d="M110 60 L145 110 L75 110 z" fill="#eceff1"/>
<path d="M150 200 L240 90 L330 200 z" fill="#90a4ae" stroke="#607d8b" stroke-width="3"/>
<path d="M240 90 L272 135 L208 135 z" fill="#eceff1"/>
<path d="M0 200 Q100 190 200 205 Q300 220 400 200 L400 260 L0 260 z" fill="#29b6f6"/>
<path d="M240 135 Q250 170 235 200" stroke="#0277bd" stroke-width="5" fill="none"/>
<text x="250" y="105" font-family="Arial" font-size="12" fill="#455a64" font-weight="bold">Peak / Snow cap</text>
<text x="55" y="245" font-family="Arial" font-size="12" fill="#01579b" font-weight="bold">River / Sea</text></svg>`
            },
            {
                title: 'Compass Rose',
                desc: 'Directions — map reading',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#f3e5f5"/>
<circle cx="200" cy="130" r="90" fill="#ffffff" stroke="#6a1b9a" stroke-width="5"/>
<circle cx="200" cy="130" r="70" fill="none" stroke="#ce93d8" stroke-width="2"/>
<path d="M200 55 L212 130 L200 205 L188 130 z" fill="#6a1b9a"/>
<path d="M125 130 L200 118 L275 130 L200 142 z" fill="#ab47bc"/>
<text x="193" y="42" font-family="Arial" font-size="18" fill="#c62828" font-weight="bold">N</text>
<text x="193" y="238" font-family="Arial" font-size="16" fill="#4a148c" font-weight="bold">S</text>
<text x="300" y="136" font-family="Arial" font-size="16" fill="#4a148c" font-weight="bold">E</text>
<text x="78" y="136" font-family="Arial" font-size="16" fill="#4a148c" font-weight="bold">W</text></svg>`
            }
        ]
    },
    {
        category: 'Mathematics',
        color: 'info',
        items: [
            {
                title: 'Clock Face',
                desc: 'Telling time practice',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#fff3e0"/>
<circle cx="200" cy="130" r="100" fill="#ffffff" stroke="#ef6c00" stroke-width="6"/>
<circle cx="200" cy="130" r="88" fill="none" stroke="#ffcc80" stroke-width="2"/>
<g stroke="#ef6c00" stroke-width="4"><line x1="200" y1="32" x2="200" y2="44"/><line x1="200" y1="216" x2="200" y2="228"/><line x1="102" y1="130" x2="114" y2="130"/><line x1="286" y1="130" x2="298" y2="130"/></g>
<g fill="#e65100" font-family="Arial" font-size="16" font-weight="bold" text-anchor="middle">
<text x="200" y="66">12</text><text x="265" y="90">1</text><text x="288" y="136">3</text><text x="265" y="185">5</text><text x="200" y="205">6</text><text x="135" y="185">7</text><text x="112" y="136">9</text><text x="135" y="90">11</text></g>
<line x1="200" y1="130" x2="200" y2="70" stroke="#37474f" stroke-width="6" stroke-linecap="round"/>
<line x1="200" y1="130" x2="255" y2="155" stroke="#37474f" stroke-width="4" stroke-linecap="round"/>
<circle cx="200" cy="130" r="6" fill="#37474f"/>
<text x="140" y="245" font-family="Arial" font-size="13" fill="#e65100" font-weight="bold">Time: 10:10</text></svg>`
            },
            {
                title: 'Fraction Pie',
                desc: 'Fractions — 3/4 shaded',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#e8eaf6"/>
<circle cx="180" cy="130" r="90" fill="#c5cae9" stroke="#303f9f" stroke-width="4"/>
<path d="M180 130 L180 40 A90 90 0 1 1 90 130 z" fill="#5c6bc0"/>
<line x1="180" y1="130" x2="180" y2="40" stroke="#303f9f" stroke-width="4"/>
<line x1="180" y1="130" x2="90" y2="130" stroke="#303f9f" stroke-width="4"/>
<line x1="180" y1="130" x2="270" y2="130" stroke="#303f9f" stroke-width="4"/>
<text x="300" y="110" font-family="Arial" font-size="40" fill="#283593" font-weight="bold" text-anchor="middle">3</text>
<line x1="280" y1="122" x2="320" y2="122" stroke="#283593" stroke-width="4"/>
<text x="300" y="160" font-family="Arial" font-size="40" fill="#283593" font-weight="bold" text-anchor="middle">4</text></svg>`
            },
            {
                title: 'Number Line',
                desc: 'Negative & positive numbers',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#fce4ec"/>
<line x1="30" y1="130" x2="370" y2="130" stroke="#880e4f" stroke-width="5"/>
<path d="M370 130 L356 122 L356 138 z" fill="#880e4f"/>
<g stroke="#880e4f" stroke-width="4">
<line x1="70" y1="118" x2="70" y2="142"/><line x1="130" y1="120" x2="130" y2="140"/><line x1="190" y1="118" x2="190" y2="142"/><line x1="250" y1="120" x2="250" y2="140"/><line x1="310" y1="118" x2="310" y2="142"/></g>
<g fill="#880e4f" font-family="Arial" font-size="18" font-weight="bold" text-anchor="middle">
<text x="70" y="168">-4</text><text x="130" y="168">-2</text><text x="190" y="168">0</text><text x="250" y="168">2</text><text x="310" y="168">4</text></g>
<circle cx="250" cy="130" r="9" fill="#e91e63"/>
<text x="120" y="215" font-family="Arial" font-size="14" fill="#ad1457" font-weight="bold">Negative</text>
<text x="255" y="215" font-family="Arial" font-size="14" fill="#ad1457" font-weight="bold">Positive</text></svg>`
            },
            {
                title: 'Basic Shapes',
                desc: '2D geometry — area & perimeter',
                svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260">
<rect width="400" height="260" fill="#e0f2f1"/>
<rect x="30" y="50" width="90" height="70" fill="#4db6ac" stroke="#00695c" stroke-width="4"/>
<circle cx="270" cy="90" r="48" fill="#4fc3f7" stroke="#01579b" stroke-width="4"/>
<path d="M330 180 L370 90 L410 180 z" fill="#ffb74d" stroke="#e65100" stroke-width="4" transform="translate(-30 0)"/>
<path d="M60 220 L130 150 L200 220 z" fill="#ba68c8" stroke="#6a1b9a" stroke-width="4" transform="translate(-40 0)"/>
<text x="55" y="95" font-family="Arial" font-size="13" fill="#004d40" font-weight="bold">Rectangle</text>
<text x="248" y="150" font-family="Arial" font-size="13" fill="#01579b" font-weight="bold">Circle</text>
<text x="330" y="175" font-family="Arial" font-size="13" fill="#e65100" font-weight="bold">Triangle</text></svg>`
            }
        ]
    }
];

const MEDIA_3D_LINKS = [
    { title: 'Solar System', demo: 'solar-system', icon: 'bi-stars', desc: 'Planets orbiting the Sun' },
    { title: 'Atomic Structure', demo: 'atom', icon: 'bi-atomic', desc: 'Electrons around a nucleus' },
    { title: 'Geometric Shapes', demo: 'geometry', icon: 'bi-box', desc: 'Cube, sphere, cone & more' },
    { title: 'Earth Globe', demo: 'earth', icon: 'bi-globe2', desc: 'Rotatable Earth model' },
    { title: 'Human Skeleton', demo: 'human-body', icon: 'bi-person-arms-up', desc: 'Body structure basics' }
];

let _mediaModalEl = null;

function openMediaLibrary() {
    if (!_mediaModalEl) _buildMediaModal();
    new bootstrap.Modal(_mediaModalEl).show();
}

function _buildMediaModal() {
    const modal = document.createElement('div');
    modal.className = 'modal fade';
    modal.id = 'mediaLibraryModal';
    modal.tabIndex = -1;

    let tabsHtml = MEDIA_LIBRARY.map((cat, i) => `
        <li class="nav-item" role="presentation">
            <button class="nav-link ${i === 0 ? 'active' : ''}" data-bs-toggle="pill" data-bs-target="#mediaTab${i}" type="button" role="tab">
                <i class="bi bi-collection me-1"></i>${cat.category}
            </button>
        </li>`).join('');

    let panesHtml = MEDIA_LIBRARY.map((cat, i) => `
        <div class="tab-pane fade ${i === 0 ? 'show active' : ''}" id="mediaTab${i}" role="tabpanel">
            <div class="row g-3">
                ${cat.items.map((it, j) => `
                    <div class="col-md-4 col-6">
                        <div class="card h-100 border" style="cursor:pointer;" onclick="insertLibraryImage(${i}, ${j})" title="Click to place on whiteboard">
                            <img src="${svgToDataUri(it.svg)}" class="card-img-top bg-white" style="height:120px;object-fit:contain;" alt="${it.title}">
                            <div class="card-body p-2 text-center">
                                <div class="fw-bold small">${it.title}</div>
                                <div class="text-muted" style="font-size:.72rem;">${it.desc}</div>
                                <span class="badge bg-${cat.color} mt-1" style="font-size:.65rem;"><i class="bi bi-plus-lg"></i> Add</span>
                            </div>
                        </div>
                    </div>`).join('')}
            </div>
        </div>`).join('');

    let links3d = MEDIA_3D_LINKS.map(m => `
        <a href="../3d/index.php?demo=${m.demo}" class="list-group-item list-group-item-action py-2" target="_blank">
            <i class="bi ${m.icon} me-2 text-primary"></i>
            <strong>${m.title}</strong>
            <small class="d-block text-muted">${m.desc}</small>
            <span class="badge bg-dark float-end mt-1">Open 3D</span>
        </a>`).join('');

    modal.innerHTML = `
        <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white py-2">
                    <h5 class="modal-title"><i class="bi bi-collection-play me-2"></i>Education Media Library</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info py-2 small mb-3">
                        <i class="bi bi-lightbulb me-1"></i>Click any image to place it on the whiteboard — free to use in class, no internet required.
                        Use the <strong>3D Models</strong> tab for interactive science & geography models.
                    </div>
                    <ul class="nav nav-pills mb-3">${tabsHtml}
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" data-bs-toggle="pill" data-bs-target="#mediaTab3d" type="button" role="tab">
                                <i class="bi bi-bounding-box-circles me-1"></i>3D Models
                            </button>
                        </li>
                    </ul>
                    <div class="tab-content">
                        ${panesHtml}
                        <div class="tab-pane fade" id="mediaTab3d" role="tabpanel">
                            <div class="list-group">${links3d}</div>
                            <div class="text-muted small mt-2"><i class="bi bi-info-circle me-1"></i>3D models open in the built-in viewer — rotate, zoom, wireframe, and use "Add to Whiteboard" to capture a snapshot onto the board.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>`;

    document.body.appendChild(modal);
    _mediaModalEl = modal;
}

function svgToDataUri(svg) {
    return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg.trim());
}

function insertLibraryImage(catIdx, itemIdx) {
    const item = MEDIA_LIBRARY[catIdx] && MEDIA_LIBRARY[catIdx].items[itemIdx];
    if (!item) return;
    insertImageFromData(svgToDataUri(item.svg));
    // close the modal after inserting
    const instance = bootstrap.Modal.getInstance(_mediaModalEl);
    if (instance) instance.hide();
}
