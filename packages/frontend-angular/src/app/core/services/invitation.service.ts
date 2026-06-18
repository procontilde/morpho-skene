import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from './api.service';

export interface Invitation {
  id: string;
  email: string;
  role: string;
  expires_at: string;
  token?: string;
  inviter?: { id: string; name: string } | null;
}

export interface InviteLookup {
  email: string;
  role: string;
}

@Injectable({ providedIn: 'root' })
export class InvitationService {
  constructor(private api: ApiService) {}

  list(): Observable<{ data: Invitation[] }> {
    return this.api.get<{ data: Invitation[] }>('/invitations');
  }

  create(email: string, role: string): Observable<Invitation> {
    return this.api.post<Invitation>('/invitations', { email, role });
  }

  revoke(id: string): Observable<{ message: string }> {
    return this.api.delete<{ message: string }>(`/invitations/${id}`);
  }

  /** Public: resolve an invite token to its email/role on the register screen. */
  lookup(token: string): Observable<InviteLookup> {
    return this.api.get<InviteLookup>(`/invitations/${token}`);
  }
}
