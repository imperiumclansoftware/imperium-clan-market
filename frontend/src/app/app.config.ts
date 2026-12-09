import { ApplicationConfig, provideBrowserGlobalErrorListeners } from '@angular/core';
import { provideHttpClient, withFetch, withInterceptors, withXsrfConfiguration } from '@angular/common/http';
import { provideRouter, withComponentInputBinding, withInMemoryScrolling } from '@angular/router';
import { provideUiIcons, provideUiKit } from 'ic-angular-uikit';
import { routes } from './app.routes';
import { apiInterceptor } from './core/api.interceptor';
import { APP_ICONS } from './core/icons';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideRouter(
      routes,
      withComponentInputBinding(),
      withInMemoryScrolling({ anchorScrolling: 'enabled', scrollPositionRestoration: 'enabled' }),
    ),
    provideHttpClient(
      withFetch(),
      withXsrfConfiguration({ cookieName: 'XSRF-TOKEN', headerName: 'X-XSRF-TOKEN' }),
      withInterceptors([apiInterceptor]),
    ),
    provideUiKit({ defaultTheme: 'imperium-dark', themes: ['imperium-dark', 'light', 'dark'], storageKey: 'icc-market-theme' }),
    provideUiIcons([APP_ICONS], { defaultSet: 'lucide' }),
  ],
};
