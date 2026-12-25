import { cloneElement, useCallback, useEffect, useRef, useState } from 'react';

export function useLoad(loader, deps = []) {
  const [state, set] = useState({ data: null, error: '', loading: true });
  const latest = useRef(0);
  const reload = useCallback(() => {
    const request = ++latest.current;
    // A slow reply to an older request (for example an earlier filter) is ignored.
    const current = () => request === latest.current;
    return loader().then((data) => current() && set({ data, error: '', loading: false }), (e) => current() && set((s) => ({ ...s, error: e.message, loading: false })));
  }, deps); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { reload(); }, [reload]);
  return { ...state, reload };
}

/** Runs an action and shows its error instead of losing it. */
export function useAction() {
  const [error, setError] = useState('');
  const [note, setNote] = useState('');
  const run = async (action, message = '') => {
    setError(''); setNote('');
    try { const r = await action(); setNote(message); return r ?? true; }
    catch (e) { setError(e.message); return false; }
  };
  const view = (error || note) && <p className={error ? 'alert' : 'note'} role={error ? 'alert' : 'status'}>{error || note}</p>;
  return { run, view };
}

export const go = (path) => { window.location.hash = path; };

export function Page({ title, actions, children }) {
  return (<div className="page"><header><h1>{title}</h1><div className="row">{actions}</div></header>{children}</div>);
}

export function State({ state, empty, children }) {
  if (state.loading) return <p className="muted">Loading…</p>;
  if (state.error) return <p className="alert" role="alert">{state.error}</p>;
  if (empty?.when(state.data)) return <p className="empty">{empty.text}</p>;
  return children;
}

export const Badge = ({ status }) => <span className={`badge ${status}`}>{status}</span>;
export const when = (iso) => (iso ? new Date(iso).toLocaleString() : '—');
/** The control is named by the label alone, so help text and option lists are not read out as its name. */
export const Field = ({ label, help, children }) => (<label className="field"><span>{label}</span>{typeof children.type === 'string' ? cloneElement(children, { 'aria-label': label }) : children}{help && <small>{help}</small>}</label>);
