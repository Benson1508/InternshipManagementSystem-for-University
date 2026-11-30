import { AppState } from 'react-native';
import { createContext, ReactNode, useCallback, useContext, useEffect, useState } from 'react';
import { getPublicLanding } from '../lib/api';

export type SiteIdentity = { name: string; motto: string; logo_url: string };

const initialSite: SiteIdentity = {
  name: 'Internship Management System',
  motto: 'Connecting students with opportunities',
  logo_url: '',
};

const SiteIdentityContext = createContext<{
  site: SiteIdentity;
  refreshSite: () => Promise<void>;
}>({
  site: initialSite,
  refreshSite: async () => {},
});

export function SiteIdentityProvider({ children }: { children: ReactNode }) {
  const [site, setSite] = useState(initialSite);
  const refreshSite = useCallback(async () => {
    try {
      const response = await getPublicLanding();
      setSite(response.site);
    } catch (error) {
      console.error('Unable to refresh shared site identity:', error);
    }
  }, []);

  useEffect(() => {
    void getPublicLanding()
      .then((response) => setSite(response.site))
      .catch((error) => console.error('Unable to load shared site identity:', error));
    const subscription = AppState.addEventListener('change', (state) => {
      if (state === 'active') void refreshSite();
    });
    return () => subscription.remove();
  }, [refreshSite]);

  return <SiteIdentityContext.Provider value={{ site, refreshSite }}>{children}</SiteIdentityContext.Provider>;
}

export function useSiteIdentity() {
  return useContext(SiteIdentityContext);
}
