import { HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { AuthService } from '../services/auth.service';
import { TenantService } from '../services/tenant.service';

export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const token = inject(AuthService).token();
  const slug = inject(TenantService).slug;
  const locale = localStorage.getItem('ms_lang') ?? 'en';

  const headers: Record<string, string> = { 'X-Locale': locale };
  if (token) headers['Authorization'] = `Bearer ${token}`;
  // Carry the tenant for clients with no resolving subdomain (mobile/PWA/bare API).
  if (slug) headers['X-Workspace'] = slug;

  return next(req.clone({ setHeaders: headers }));
};
