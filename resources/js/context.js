import { createContext, useContext } from 'react';

/** Session, colleagues, pipelines and custom fields, shared by every screen. */
export const AppContext = createContext(null);
export const useApp = () => useContext(AppContext);
