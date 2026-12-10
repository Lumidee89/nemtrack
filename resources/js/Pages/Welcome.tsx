import Icon from '@/Components/Icon';
import { PageProps } from '@/types';
import { Head, Link } from '@inertiajs/react';

const modules = [
    { code: 'VAS', href: 'visitors', tag: 'Start here', title: 'Visitor authorization', text: 'Time-bound QR passes, identity checks, and entry & exit tracking.', color: 'blue', icon: 'badge' },
    { code: 'PAS', href: 'pickup', tag: 'Schools', title: 'Pickup authorization', text: 'Approved people, secure PINs, and accountable student handovers.', color: 'orange', icon: 'users' },
    { code: 'VTS', href: 'vts', tag: 'Mobility', title: 'Vehicle tracking', text: 'Live fleet location, driver status, speed, and device health.', color: 'aqua', icon: 'truck' },
    { code: 'PBS', href: 'pbs', tag: 'Safety', title: 'Panic & emergency', text: 'Critical alerts, coordinated responders, and a full incident timeline.', color: 'violet', icon: 'alert' },
];

const safeguards = [
    { icon: 'layers', title: 'Tenant-isolated data', text: 'Every organization’s records stay separate.' },
    { icon: 'key', title: 'Permission-based access', text: 'Each role sees only what it is allowed to.' },
    { icon: 'clock', title: 'Expiring & revocable passes', text: 'Access ends on time, or the moment you revoke it.' },
    { icon: 'book', title: 'Immutable audit trails', text: 'Every decision is recorded for accountability.' },
];

const steps = [
    { title: 'Authorize', text: 'A trusted user creates a secure, time-bound permission.' },
    { title: 'Verify', text: 'Security confirms QR, PIN, identity, and access rules.' },
    { title: 'Track', text: 'Every movement becomes part of the live record.' },
    { title: 'Respond', text: 'Teams get immediate context when safety needs attention.' },
];

function Brand() {
    return <span className="brand"><span className="brand-mark">N</span><span>NEMTRACK<small>SECURE EVERY MOVE</small></span></span>;
}

export default function Welcome({ auth }: PageProps) {
    const start = auth.user ? '/dashboard' : '/register';
    return <>
        <Head title="Secure every move" />
        <div className="landing">
            <nav className="landing-nav">
                <Link href="/"><Brand /></Link>
                <div className="landing-links"><a href="#platform">Platform</a><a href="#security">Security</a><a href="#how-it-works">How it works</a></div>
                <div className="landing-auth">
                    {auth.user
                        ? <Link className="pill-cta" href="/dashboard">Open dashboard<i><Icon name="arrow" /></i></Link>
                        : <><Link href="/login">Sign in</Link><Link className="pill-cta" href="/register">Get started<i><Icon name="arrow" /></i></Link></>}
                </div>
            </nav>

            <main>
                <section className="hero">
                    <span className="hero-watermark" aria-hidden="true">NMT</span>
                    <div className="hero-copy">
                        <span className="eyebrow">One platform. Every movement.</span>
                        <h1>Secure<br /><em>every</em><br />move.</h1>
                        <p>Visitor access, student pickup, vehicle intelligence, and emergency response in one platform, so you always know who is moving, where, and why.</p>
                        <div className="hero-actions">
                            <Link className="pill-cta" href={start}>Start securing today<i><Icon name="arrow" /></i></Link>
                            <a className="play-link" href="#how-it-works"><i><Icon name="play" className="h-3.5 w-3.5" /></i>See how it works</a>
                        </div>
                    </div>
                    <div className="hero-visual">
                        <div className="hero-console">
                            <div className="console-top"><span><i /> Greenfield Academy</span><b>LIVE</b></div>
                            <div className="console-main">
                                <div className="console-greeting"><span>COMMAND CENTRE</span><h3>Everything is secure.</h3><p>4 modules protecting your organization</p></div>
                                <div className="console-stats"><div><span className="blue"><Icon name="badge" className="h-4 w-4" /></span><b>24</b><small>Visitors</small></div><div><span className="orange"><Icon name="users" className="h-4 w-4" /></span><b>17</b><small>Pickups</small></div><div><span className="aqua"><Icon name="truck" className="h-4 w-4" /></span><b>8</b><small>Vehicles</small></div></div>
                                <div className="console-event"><span><Icon name="check" className="h-4 w-4" /></span><div><b>Visitor verified</b><small>Ada Mensah · Main Gate · now</small></div><em>Granted</em></div>
                                <div className="console-event"><span className="orange"><Icon name="pin" className="h-4 w-4" /></span><div><b>Bus 04 arrived safely</b><small>North Campus · 2 min ago</small></div><em>Tracked</em></div>
                            </div>
                        </div>
                        <nav className="hero-rail" aria-label="Modules">
                            {modules.map(m => <a key={m.code} href="#platform" title={m.title}><Icon name={m.icon} className="h-4 w-4" /></a>)}
                        </nav>
                    </div>
                </section>

                <section id="security" className="feature-panel">
                    <div className="feature-art" aria-hidden="true"><span className="feature-ring"><span><Icon name="shield" className="h-14 w-14" /></span></span><i>ENCRYPTED · AUDITED · ISOLATED</i></div>
                    <div className="feature-copy">
                        <span className="eyebrow">Security by design</span>
                        <h2>Built for decisions<br />that affect real people.</h2>
                        <div className="feature-grid">
                            {safeguards.map(f => <div key={f.title}><span><Icon name={f.icon} /></span><div><b>{f.title}</b><p>{f.text}</p></div></div>)}
                        </div>
                    </div>
                </section>

                <section id="platform" className="platform-section">
                    <div className="section-heading"><span className="eyebrow">The NEMTRACK platform</span><h2>Four systems. One source of truth.</h2><p>Activate only what you need today. Add more protection as your organization grows.</p></div>
                    <div className="landing-modules">
                        {modules.map((m, i) => <Link key={m.code} href={auth.user ? `/portal/${m.href}` : '/register'} className={i === 0 ? 'featured' : ''}>
                            <span className="module-tag">{m.tag}</span>
                            <span className={`module-symbol ${m.color}`}><Icon name={m.icon} className="h-8 w-8" /></span>
                            <h3>{m.title}</h3>
                            <p>{m.text}</p>
                            <footer><b>{m.code}</b><i><Icon name="arrow" className="h-4 w-4" /></i></footer>
                        </Link>)}
                    </div>
                    <div className="section-cta"><Link className="pill-cta" href={start}>{auth.user ? 'Open your workspace' : 'Choose your modules'}<i><Icon name="arrow" /></i></Link></div>
                </section>

                <section id="how-it-works" className="workflow-section">
                    <div>
                        <span className="eyebrow">From request to safe arrival</span>
                        <h2>Every critical<br />journey, verified.</h2>
                        <p>Replace paper logs, phone calls, and uncertain handovers with secure workflows that keep people informed and accountable.</p>
                        <ol>{steps.map((s, i) => <li key={s.title}><b>{String(i + 1).padStart(2, '0')}</b><span><strong>{s.title}</strong><small>{s.text}</small></span></li>)}</ol>
                    </div>
                    <div className="workflow-visual" aria-hidden="true">
                        <span className="workflow-watermark">READY<br />TO RESPOND</span>
                        <div className="workflow-card">
                            <div className="console-event"><span><Icon name="check" className="h-4 w-4" /></span><div><b>Pass authorized</b><small>Valid today · 08:00 – 18:00</small></div><em>01</em></div>
                            <div className="console-event"><span><Icon name="scan" className="h-4 w-4" /></span><div><b>QR verified at Main Gate</b><small>Identity and rules confirmed</small></div><em>02</em></div>
                            <div className="console-event"><span className="orange"><Icon name="pin" className="h-4 w-4" /></span><div><b>Movement recorded</b><small>Added to the live audit trail</small></div><em>03</em></div>
                        </div>
                    </div>
                </section>

                <section className="proof"><span>BUILT FOR ORGANIZATIONS THAT PROTECT PEOPLE</span><div>{['Schools', 'Estates', 'Hospitals', 'Corporations', 'Government', 'Events'].map(x => <b key={x}>{x}</b>)}</div></section>

                <section className="landing-cta"><span className="eyebrow">Ready to secure every move?</span><h2>Bring clarity to every gate,<br />pickup, vehicle, and emergency.</h2><Link className="pill-cta light" href={start}>Launch NEMTRACK<i><Icon name="arrow" /></i></Link></section>
            </main>
            <footer className="landing-footer"><Brand /><p>© 2026 NEMTEK. Secure mobility and access infrastructure.</p></footer>
        </div>
    </>;
}
