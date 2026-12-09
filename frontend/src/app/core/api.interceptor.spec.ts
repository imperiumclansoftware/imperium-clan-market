import { DOCUMENT } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { apiInterceptor } from './api.interceptor';

describe('apiInterceptor', () => {
  function setup(baseURI?: string): { http: HttpClient; backend: HttpTestingController } {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(withInterceptors([apiInterceptor])),
        provideHttpClientTesting(),
        ...(baseURI ? [{ provide: DOCUMENT, useValue: { baseURI } as Document }] : []),
      ],
    });
    return { http: TestBed.inject(HttpClient), backend: TestBed.inject(HttpTestingController) };
  }

  it('envoie les credentials uniquement vers l’API', () => {
    const { http, backend } = setup();
    http.get('/api/v1/plugins').subscribe();
    http.get('https://cdn.example.com/data.json').subscribe();

    expect(backend.expectOne('/api/v1/plugins').request.withCredentials).toBe(true);
    expect(backend.expectOne('https://cdn.example.com/data.json').request.withCredentials).toBe(false);
    backend.verify();
  });

  it('préfixe les appels API par le <base href>', () => {
    const { http, backend } = setup('https://dev.example.org/proxy/4310/');
    http.get('/api/v1/plugins').subscribe();
    backend.expectOne('/proxy/4310/api/v1/plugins');
    backend.verify();
  });
});
