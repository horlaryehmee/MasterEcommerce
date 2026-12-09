/**
 * Round flag for a currency, drawn as inline SVG (flag emoji show as plain
 * letters on Windows). Simplified so they stay recognisable at 16–32px.
 * Unknown currencies fall back to the currency symbol in a circle.
 */

/** Five-pointed star centred on (cx, cy). */
function star(cx, cy, r) {
    const pts = [];
    for (let i = 0; i < 10; i++) {
        const radius = i % 2 ? r * 0.4 : r;
        const a = (Math.PI / 5) * i - Math.PI / 2;
        pts.push(`${(cx + radius * Math.cos(a)).toFixed(2)},${(cy + radius * Math.sin(a)).toFixed(2)}`);
    }
    return pts.join(' ');
}

// All drawn on a 30 × 20 canvas; the round frame crops the middle.
const FLAGS = {
    NGN: (
        <>
            <rect width="30" height="20" fill="#fff" />
            <rect width="10" height="20" fill="#008751" />
            <rect x="20" width="10" height="20" fill="#008751" />
        </>
    ),
    USD: (
        <>
            <rect width="30" height="20" fill="#fff" />
            {[0, 2, 4, 6, 8, 10, 12].map((i) => (
                <rect key={i} y={(i * 20) / 13} width="30" height={20 / 13} fill="#B22234" />
            ))}
            <rect width="14" height={(7 * 20) / 13} fill="#3C3B6E" />
            {[
                [3, 2.5], [7, 2.5], [11, 2.5],
                [5, 5.4], [9, 5.4],
                [3, 8.3], [7, 8.3], [11, 8.3],
            ].map(([x, y]) => (
                <circle key={`${x}-${y}`} cx={x} cy={y} r="0.85" fill="#fff" />
            ))}
        </>
    ),
    GBP: (
        <>
            <rect width="30" height="20" fill="#012169" />
            <path d="M0,0 L30,20 M30,0 L0,20" stroke="#fff" strokeWidth="4" />
            <path d="M0,0 L30,20 M30,0 L0,20" stroke="#C8102E" strokeWidth="1.5" />
            <path d="M15,0 V20 M0,10 H30" stroke="#fff" strokeWidth="6" />
            <path d="M15,0 V20 M0,10 H30" stroke="#C8102E" strokeWidth="3.4" />
        </>
    ),
    EUR: (
        <>
            <rect width="30" height="20" fill="#003399" />
            {Array.from({ length: 12 }, (_, i) => {
                const a = (Math.PI / 6) * i;
                return <polygon key={i} points={star(15 + 5.6 * Math.cos(a), 10 + 5.6 * Math.sin(a), 1.1)} fill="#FFCC00" />;
            })}
        </>
    ),
    GHS: (
        <>
            <rect width="30" height="20" fill="#006B3F" />
            <rect width="30" height="13.34" fill="#FCD116" />
            <rect width="30" height="6.67" fill="#CE1126" />
            <polygon points={star(15, 10.3, 3.6)} fill="#000" />
        </>
    ),
    KES: (
        <>
            <rect width="30" height="20" fill="#fff" />
            <rect width="30" height="6" fill="#000" />
            <rect y="7" width="30" height="6" fill="#BB0000" />
            <rect y="14" width="30" height="6" fill="#006600" />
            <ellipse cx="15" cy="10" rx="3" ry="6.2" fill="#BB0000" stroke="#fff" strokeWidth="0.6" />
            <ellipse cx="15" cy="10" rx="1.1" ry="3.4" fill="#000" />
        </>
    ),
    ZAR: (
        <>
            <rect width="30" height="10" fill="#E03C31" />
            <rect y="10" width="30" height="10" fill="#001489" />
            <path d="M0,0 L13,10 L0,20 M13,10 H30" stroke="#fff" strokeWidth="6.6" fill="none" />
            <path d="M0,0 L13,10 L0,20 M13,10 H30" stroke="#007749" strokeWidth="4" fill="none" />
            <polygon points="0,3.2 9,10 0,16.8" fill="#FFB612" />
            <polygon points="0,5 6.6,10 0,15" fill="#000" />
        </>
    ),
};

export default function CurrencyFlag({ code, symbol, size = 20, className = '' }) {
    const flag = FLAGS[code];
    if (!flag) {
        return (
            <span
                className={`inline-flex shrink-0 items-center justify-center rounded-full bg-white font-semibold text-stone-800 ring-1 ring-stone-200 ${className}`}
                style={{ width: size, height: size, fontSize: Math.round(size * 0.5) }}
                aria-hidden
            >
                {symbol}
            </span>
        );
    }
    return (
        // The span does the round crop (border-radius on an <svg> doesn't clip in every browser).
        <span className={`inline-block shrink-0 overflow-hidden rounded-full ring-1 ring-stone-900/10 ${className}`} style={{ width: size, height: size }} aria-hidden>
            <svg viewBox="0 0 30 20" preserveAspectRatio="xMidYMid slice" width={size} height={size} className="block">
                {flag}
            </svg>
        </span>
    );
}
