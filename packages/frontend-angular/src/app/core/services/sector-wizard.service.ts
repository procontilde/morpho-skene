import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from './api.service';
import { FieldType } from './entity.service';

export interface SuggestedField {
  name: string;
  label: string;
  type: FieldType;
  required: boolean;
  default_checked: boolean;
}

export interface RelationshipQuestion {
  id: string;
  question: string;
  yes_creates?: { type: string; target: string };
  yes_suggests_entity?: string;
}

export interface EntitySuggestion {
  display_name: string;
  slug: string;
  description: string;
  suggested_fields: SuggestedField[];
  relationship_questions: RelationshipQuestion[];
}

export interface SectorSuggestionsResponse {
  sector: string;
  entities: EntitySuggestion[];
}

@Injectable({ providedIn: 'root' })
export class SectorWizardService {
  constructor(private api: ApiService) {}

  suggestEntities(sector: string): Observable<SectorSuggestionsResponse> {
    return this.api.post<SectorSuggestionsResponse>('/ai/suggest-entities', { sector });
  }
}
