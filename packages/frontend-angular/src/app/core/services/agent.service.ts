import { Injectable, signal } from '@angular/core';
import { Observable } from 'rxjs';
import { finalize, map } from 'rxjs/operators';
import { ApiService } from './api.service';
import { EntityRelationship, SchemaField } from './entity.service';

export interface AgentMessage {
  role: 'user' | 'assistant';
  content: string;
}

export interface AgentEntity {
  display_name: string;
  slug: string;
  schema_definition: SchemaField[];
  relationships: EntityRelationship[];
}

export interface AgentReply {
  reply: string;
  schema: { entities: AgentEntity[] } | null;
  done: boolean;
}

@Injectable({ providedIn: 'root' })
export class AgentService {
  readonly isLoading = signal(false);

  constructor(private api: ApiService) {}

  chat(message: string, history: AgentMessage[]): Observable<AgentReply> {
    this.isLoading.set(true);
    return this.api
      .post<AgentReply>('/ai/agent', { message, history })
      .pipe(finalize(() => this.isLoading.set(false)));
  }
}
