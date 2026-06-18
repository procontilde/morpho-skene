import {
  Component, signal, computed,
  ViewChild, ElementRef, inject,
} from '@angular/core';
import { Router } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { TranslatePipe } from '@ngx-translate/core';
import { forkJoin, of } from 'rxjs';
import { catchError } from 'rxjs/operators';
import { AgentService, AgentMessage, AgentEntity } from '../../../core/services/agent.service';
import { EntityService } from '../../../core/services/entity.service';

type Phase = 'chatting' | 'reviewing' | 'applying' | 'done';

@Component({
  selector: 'app-agent-wizard',
  standalone: true,
  imports: [FormsModule, TranslatePipe],
  templateUrl: './agent-wizard.html',
  styleUrl:    './agent-wizard.scss',
})
export class AgentWizard {
  private agentSvc  = inject(AgentService);
  private entitySvc = inject(EntityService);
  private router    = inject(Router);

  @ViewChild('bottom') private bottomEl!: ElementRef<HTMLDivElement>;

  readonly phase     = signal<Phase>('chatting');
  readonly messages  = signal<AgentMessage[]>([]);
  readonly schema    = signal<AgentEntity[]>([]);
  readonly inputText = signal('');
  readonly progress  = signal({ current: 0, total: 0 });
  readonly applyErrors = signal<string[]>([]);

  readonly isLoading = this.agentSvc.isLoading;
  readonly canSend   = computed(() =>
    this.inputText().trim().length > 0 && !this.isLoading() && this.phase() === 'chatting'
  );

  send(): void {
    const text = this.inputText().trim();
    if (!text || this.isLoading()) return;

    this.inputText.set('');
    const history = this.messages();
    this.messages.update(m => [...m, { role: 'user', content: text }]);
    this.scrollToBottom();

    this.agentSvc.chat(text, history).subscribe({
      next: reply => {
        this.messages.update(m => [...m, { role: 'assistant', content: reply.reply }]);
        this.scrollToBottom();

        if (reply.done && reply.schema?.entities?.length) {
          this.schema.set(reply.schema.entities);
          this.phase.set('reviewing');
        }
      },
      error: () => {
        this.messages.update(m => [
          ...m,
          { role: 'assistant', content: '⚠ Error al conectar con el agente. Inténtalo de nuevo.' },
        ]);
        this.scrollToBottom();
      },
    });
  }

  confirmSchema(): void {
    const entities = this.schema();
    if (!entities.length) return;

    this.phase.set('applying');
    this.progress.set({ current: 0, total: entities.length });
    this.applyErrors.set([]);

    const creates = entities.map(e =>
      this.entitySvc.create(e).pipe(
        catchError(() => {
          this.applyErrors.update(errs => [...errs, e.display_name]);
          return of(null);
        })
      )
    );

    let done = 0;
    const tick = () => {
      done++;
      this.progress.update(p => ({ ...p, current: done }));
    };

    forkJoin(creates.map(obs => obs.pipe(catchError(() => of(null))))).subscribe({
      next: () => {
        entities.forEach(() => tick());
        this.phase.set('done');
      },
    });
  }

  backToChat(): void {
    this.phase.set('chatting');
  }

  goToEntities(): void {
    this.router.navigate(['/dashboard/entities']);
  }

  onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      this.send();
    }
  }

  fieldCount(entity: AgentEntity): number {
    return entity.schema_definition?.length ?? 0;
  }

  private scrollToBottom(): void {
    setTimeout(() => this.bottomEl?.nativeElement?.scrollIntoView({ behavior: 'smooth' }), 60);
  }
}
