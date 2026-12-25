import { StrictMode, useCallback, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { api } from './api';
import Auth from './Auth';
import { AppContext } from './context';
import Dashboard from './Dashboard';
import Import from './Import';
import { Notifications, Search } from './Misc';
import Board from './Pipeline';
import { Detail, List } from './Records';
import Settings from './Settings';
import Tasks from './Tasks';
import { go } from './ui';
import './style.css';

function App() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [route, setRoute] = useState(window.location.hash.slice(2));
  const [unread, setUnread] = useState(0);

  const refresh = useCallback(async () => {
    try {
      const session = await api('/auth/state');
      if (!session.user || !session.organization) return setData({ session });
      const [members, pipelines, customFields] = await Promise.all([api('users'), api('pipelines'), api('custom-fields')]);
      return setData({ session, members, pipelines, customFields });
    } catch (e) { return setError(e.message); }
  }, []);
  const refreshUnread = useCallback(() => api('notifications').then((n) => setUnread(n.unread), () => {}), []);

  useEffect(() => { refresh(); }, [refresh]);
  useEffect(() => {
    const change = () => setRoute(window.location.hash.slice(2));
    window.addEventListener('hashchange', change);
    return () => window.removeEventListener('hashchange', change);
  }, []);
  useEffect(() => { if (data?.members) refreshUnread(); }, [data, route, refreshUnread]);

  if (error) return <p className="alert">{error}</p>;
  if (!data) return <p className="muted">Loading…</p>;
  const { session } = data;
  const [section, id] = route.split('/');
  if (!session.user) return <Auth registration={session.registration_open} invite={section === 'invite' ? id : ''} onDone={refresh} />;

  const logout = async () => { await api('/auth/logout', { method: 'POST' }); window.location.assign('/'); };
  if (!session.organization) {
    return (
      <main className="auth"><div className="card">
        <h2>No organization</h2><p>You do not belong to an organization at the moment.</p>
        <button className="primary" onClick={async () => { const name = window.prompt('Organization name'); if (name) { await api('organizations', { method: 'POST', body: { name } }); await refresh(); } }}>Create one</button>
        <button onClick={logout}>Sign out</button>
      </div></main>
    );
  }
  if (section === 'invite' && id) {
    const accept = async () => { try { await api('invitations/accept', { method: 'POST', body: { invite: id } }); go('/'); await refresh(); } catch (e) { setError(e.message); } };
    return (<main className="auth"><div className="card"><h2>Join an organization</h2><button className="primary" onClick={accept}>Accept invitation</button><button onClick={() => go('/')}>Not now</button></div></main>);
  }

  const level = { viewer: 0, sales: 1, manager: 2, admin: 3 }[session.role];
  const context = {
    ...data, refresh, refreshUnread,
    zone: session.organization.timezone, currency: session.organization.currency ?? 'INR',
    can: { write: level >= 1, manage: level >= 2, admin: level >= 3, userId: session.user.id },
  };
  const links = [['', 'Dashboard'], ['leads', 'Leads'], ['contacts', 'Contacts'], ['companies', 'Companies'], ['pipeline', 'Pipeline'], ['tasks', 'Tasks'],
    ...(context.can.manage ? [['import', 'Import']] : []), ['search', 'Search'], ['notifications', unread ? `Notifications (${unread})` : 'Notifications'], ['settings', 'Settings']];
  const records = ['leads', 'contacts', 'companies', 'deals'];
  const pages = { '': <Dashboard />, pipeline: <Board />, tasks: <Tasks />, import: <Import />, search: <Search initial="" />, notifications: <Notifications />, settings: <Settings /> };
  const page = records.includes(section) ? (id ? <Detail key={`${section}/${id}`} entity={section} id={id} /> : <List key={section} entity={section} />) : pages[section];
  const switchTo = async (organization_id) => { await api('switch', { method: 'POST', body: { organization_id } }); go('/'); setData(null); await refresh(); };

  return (
    <AppContext.Provider value={context}>
      <div className="shell">
        <aside className="nav">
          <a className="brand" href="#/"><img src="/logo.webp" alt="Tryone Digital Labs" /><strong>LeadFlow</strong></a>
          {links.map(([key, text]) => <a key={key} href={`#/${key}`} aria-current={section === key || (key === 'pipeline' && section === 'deals') ? 'page' : undefined}>{text}</a>)}
          <span className="spacer" />
          <select aria-label="Organization" value={session.organization.id} onChange={(e) => switchTo(Number(e.target.value))}>{session.organizations.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</select>
          {session.role === 'viewer' && <span className="muted">Read only access</span>}
          <button onClick={logout}>Sign out</button>
        </aside>
        <main key={session.organization.id}>{page || <p className="empty">Page not found.</p>}</main>
      </div>
    </AppContext.Provider>
  );
}

createRoot(document.getElementById('root')).render(<StrictMode><App /></StrictMode>);
