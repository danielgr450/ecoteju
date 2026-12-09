import { Injectable } from '@angular/core';
import { pipeline } from '@huggingface/transformers';

type ZeroShotClassifier = (image: string, labels: string[]) => Promise<Array<{ label: string; score: number }>>;

@Injectable({ providedIn: 'root' })
export class ContainerVisionService {
  private model?: Promise<ZeroShotClassifier>;

  private loadModel(): Promise<ZeroShotClassifier> {
    this.model ??= pipeline('zero-shot-image-classification', 'Xenova/clip-vit-base-patch32') as unknown as Promise<ZeroShotClassifier>;
    return this.model;
  }

  async isContainer(imageDataUrl: string): Promise<boolean> {
    const classifier = await this.loadModel();
    const result = await classifier(imageDataUrl, [
      'a photograph of a waste container or garbage bin',
      'a photograph that does not show a waste container',
    ]);
    const container = result.find(item => item.label === 'a photograph of a waste container or garbage bin');
    return Boolean(container && container.score >= 0.70);
  }
}
