import { Link, router, usePage } from '@inertiajs/react';
import { PageProps } from '@/types';
import { PropsWithChildren, ReactNode, useEffect, useState } from 'react';
import Icon from '@/Components/Icon';

const nav = [['Dashboard', 'grid', '/dashboard'], ['Organizations', 'building', '/portal/organizations'], ['People', 'users', '/portal/people'], ['Visitors', 'badge', '/portal/visitors'], ['Invitations', 'mail', '/portal/invitations'], ['Entry & exit', 'scan', '/portal/entry-exit'], ['Students', 'book', '/portal/students'], ['Pickup', 'shield', '/portal/pickup'], ['Vehicle tracking', 'truck', '/portal/vts'], ['Panic & emergency', 'alert', '/portal/pbs'], ['Reports', 'chart', '/portal/reports'], ['Audit logs', 'clock', '/portal/audit-logs']];

export default function Authenticated({ header, children }: PropsWithChildren<{ header?: ReactNode }>) {
    const page = usePage<PageProps>().props;
    const user = page.auth.user;
    const invitationCount = page.navigation?.activeInvitations ?? 0;
    const notifications = page.notifications?.items ?? [];
    const unreadCount = page.notifications?.unreadCount ?? 0;
    const enabledModules = page.enabledModules ?? [];
    const [open, setOpen] = useState(false);
    const [notificationsOpen, setNotificationsOpen] = useState(false);
    const criticalAlert = notifications.find(item => item.type === 'critical' && !item.read_at);
    const roleAccess: Record<string, string[]> = {
        super_admin: nav.map(item => item[2]),
        organization_admin: ['/dashboard','/portal/people','/portal/visitors','/portal/invitations','/portal/entry-exit','/portal/students','/portal/pickup','/portal/vts','/portal/pbs','/portal/reports','/portal/audit-logs'],
        security_officer: ['/dashboard','/portal/entry-exit','/portal/pickup','/portal/vts','/portal/pbs'],
        staff: ['/dashboard','/portal/visitors','/portal/invitations','/portal/vts','/portal/pbs'],
        resident: ['/dashboard','/portal/visitors','/portal/invitations','/portal/pbs'],
        parent: ['/dashboard','/portal/students','/portal/pickup','/portal/pbs'], guardian: ['/dashboard','/portal/students','/portal/pickup','/portal/pbs'],
    };
    const moduleForPath:Record<string,string>={'/portal/visitors':'VAS','/portal/invitations':'VAS','/portal/entry-exit':'VAS','/portal/students':'PAS','/portal/pickup':'PAS','/portal/vts':'VTS','/portal/pbs':'PBS'};
    const visible = (items: string[][]) => items.filter(item => (roleAccess[user.role ?? ''] ?? ['/dashboard']).includes(item[2]) && (!moduleForPath[item[2]] || enabledModules.includes(moduleForPath[item[2]])));
    useEffect(() => { const timer = window.setInterval(() => router.reload({ only: ['notifications', 'navigation'] }), 15000); return () => window.clearInterval(timer); }, []);
    return <div className="app-shell">
        {criticalAlert && <div className="critical-alert-backdrop"><section className="critical-alert-dialog" role="alertdialog" aria-modal="true"><span>!</span><small>CRITICAL SECURITY ALERT</small><h2>{criticalAlert.title}</h2><p>{criticalAlert.message}</p><div><button className="btn-secondary" onClick={() => { router.patch(`/notifications/${criticalAlert.id}/read`, {}, { preserveScroll: true }); if (criticalAlert.action_url) router.visit(criticalAlert.action_url); }}>Open response console</button><button className="danger-action" onClick={() => router.patch(`/notifications/${criticalAlert.id}/read`, {}, { preserveScroll: true })}>Acknowledge</button></div></section></div>}
        {open && <button aria-label="Close navigation" className="nav-scrim" onClick={() => setOpen(false)} />}
        <aside className={`sidebar ${open ? 'sidebar-open' : ''}`}>
            <Link href="/dashboard" className="brand"><span className="brand-mark">N</span><span>NEMTRACK<small>SECURE EVERY MOVE</small></span></Link>
            <div className="org-chip"><span className="org-avatar">{user.role === 'super_admin' ? 'NT' : (user.organization?.name ?? 'NM').slice(0, 2).toUpperCase()}</span><span><strong>{user.role === 'super_admin' ? 'NEMTRACK Platform' : user.organization?.name ?? 'Organization'}</strong><small>{user.role === 'super_admin' ? 'Super administrator console' : 'Organization portal'}</small></span><span className="chevron">⌄</span></div>
            <nav className="side-nav" aria-label="Main navigation"><p>WORKSPACE</p>{visible(nav.slice(0,3)).map(([label,icon,href])=><Link key={label} href={href} className={location.pathname===href?'active':''}><Icon name={icon}/>{label}</Link>)}{visible(nav.slice(3,8)).length>0&&<p>ACCESS CONTROL</p>}{visible(nav.slice(3,8)).map(([label,icon,href])=><Link key={label} href={href} className={location.pathname===href?'active':''}><Icon name={icon}/>{label}{label==='Invitations'&&invitationCount>0&&<em>{invitationCount>99?'99+':invitationCount}</em>}</Link>)}{visible(nav.slice(8,10)).length>0&&<p>SAFETY & MOBILITY</p>}{visible(nav.slice(8,10)).map(([label,icon,href])=><Link key={label} href={href} className={location.pathname===href?'active':''}><Icon name={icon}/>{label}</Link>)}{visible(nav.slice(10)).length>0&&<p>INSIGHTS</p>}{visible(nav.slice(10)).map(([label,icon,href])=><Link key={label} href={href} className={location.pathname===href?'active':''}><Icon name={icon}/>{label}</Link>)}</nav>
            <div className="sidebar-help"><span>?</span><strong>Need help?</strong><small>Visit the support centre</small></div>
        </aside>
        <section className="workspace"><header className="topbar"><button className="menu-button" onClick={() => setOpen(true)}><Icon name="menu" /></button><div className="global-search"><Icon name="search" /><input aria-label="Search" placeholder="Search people, passes, students..." /><kbd>⌘ K</kbd></div><div className="notification-wrap"><button className="icon-button icon-button-dark" aria-label={`Notifications, ${unreadCount} unread`} onClick={() => setNotificationsOpen(v => !v)}><Icon name="bell" />{unreadCount > 0 && <i />}</button>{notificationsOpen && <div className="notification-panel"><header><div><b>Notifications</b><span>{unreadCount} unread</span></div>{unreadCount > 0 && <button onClick={() => router.post('/notifications/read-all', {}, { preserveScroll: true })}>Mark all read</button>}</header><div className="notification-list">{notifications.length ? notifications.map(item => <button key={item.id} className={item.read_at ? 'read' : ''} onClick={() => { if (!item.read_at) router.patch(`/notifications/${item.id}/read`, {}, { preserveScroll: true }); setNotificationsOpen(false); if (item.action_url) router.visit(item.action_url); }}><span className={`notification-symbol ${item.type}`}>{item.type === 'critical' ? '!' : '✓'}</span><div><b>{item.title}</b><p>{item.message}</p><small>{new Date(item.created_at).toLocaleString()}</small></div>{!item.read_at && <i />}</button>) : <div className="notification-empty"><span>♧</span><b>You’re all caught up</b><p>New security activity will appear here.</p></div>}</div></div>}</div><Link href={route('profile.edit')} className="user-chip"><span>{user.name?.split(' ').map((n: string) => n[0]).join('').slice(0, 2)}</span><span><strong>{user.name}</strong><small>{user.role?.replaceAll('_',' ') ?? 'Administrator'}</small></span></Link><Link href={route('logout')} method="post" as="button" className="header-logout" title="Sign out"><Icon name="arrow" /><b>Log out</b></Link></header>{header}<main className="main-content">{children}</main></section>
    </div>;
}
