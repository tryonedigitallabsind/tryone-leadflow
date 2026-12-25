import { useEffect, useState } from 'react';
import { api } from './api';
import { Field, go, useAction } from './ui';

export default function Auth({ registration, invite, onDone }) {
  const reset = window.location.pathname.startsWith('/reset-password/') ? window.location.pathname.split('/').pop() : '';
  const [mode, setMode] = useState(reset ? 'reset' : 'login');
  const [invitation, setInvitation] = useState(null);
  const [form, setForm] = useState({ name: '', organization: '', email: new URLSearchParams(window.location.search).get('email') || '', password: '', password_confirmation: '' });
  const { run, view } = useAction();
  const input = (name, props) => <input value={form[name]} onChange={(e) => setForm({ ...form, [name]: e.target.value })} required {...props} />;

  useEffect(() => {
    if (!invite) return;
    run(async () => {
      const found = await api(`/auth/invite/${invite}`);
      setInvitation(found);
      setForm((f) => ({ ...f, email: found.email }));
      setMode(found.has_account ? 'login' : 'register');
    });
  }, [invite]); // eslint-disable-line react-hooks/exhaustive-deps

  const submit = async (e) => {
    e.preventDefault();
    if (mode === 'forgot') return run(() => api('/auth/forgot', { method: 'POST', body: { email: form.email } }), 'If that address has an account, a reset link has been sent.');
    if (mode === 'reset') {
      const ok = await run(() => api('/auth/reset', { method: 'POST', body: { ...form, token: reset } }));
      if (ok) window.location.assign('/');
      return ok;
    }
    const ok = await run(async () => {
      await api(`/auth/${mode}`, { method: 'POST', body: { ...form, ...(invitation && { invite }) } });
      if (invitation && mode === 'login') await api('invitations/accept', { method: 'POST', body: { invite } });
    });
    if (ok) { go('/'); await onDone(); }
    return ok;
  };

  const title = { login: 'Sign in', register: 'Create account', forgot: 'Reset password', reset: 'Choose a new password' }[mode];
  const fresh = mode === 'register' || mode === 'reset';
  return (
    <main className="auth">
      <form onSubmit={submit} className="card">
        <img src="/logo.webp" alt="Tryone Digital Labs" className="logo" />
        <h1>LeadFlow</h1>
        <p className="muted">Capture. Convert. Grow.</p>
        <h2>{title}</h2>
        {invitation && <p className="note">You are invited to join {invitation.organization}.</p>}
        {mode === 'register' && <Field label="Your name">{input('name', { autoComplete: 'name' })}</Field>}
        {mode === 'register' && !invitation && <Field label="Organization name">{input('organization', { autoComplete: 'organization' })}</Field>}
        <Field label="Email">{input('email', { type: 'email', autoComplete: 'email', readOnly: !!invitation })}</Field>
        {mode !== 'forgot' && <Field label="Password" help={fresh ? 'At least 10 characters with letters and numbers.' : ''}>{input('password', { type: 'password', autoComplete: fresh ? 'new-password' : 'current-password', minLength: fresh ? 10 : 1 })}</Field>}
        {fresh && <Field label="Repeat password">{input('password_confirmation', { type: 'password', autoComplete: 'new-password' })}</Field>}
        {view}
        <button className="primary">{title}</button>
        <div className="row links">
          {mode !== 'login' && <button type="button" className="link" onClick={() => setMode('login')}>Sign in instead</button>}
          {mode === 'login' && (registration || invitation) && <button type="button" className="link" onClick={() => setMode('register')}>New here? Create an account</button>}
          {mode === 'login' && <button type="button" className="link" onClick={() => setMode('forgot')}>Forgot password?</button>}
        </div>
      </form>
    </main>
  );
}
