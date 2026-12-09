import { NodeViewWrapper } from '@tiptap/react';
import type { ReactNodeViewProps } from '@tiptap/react';
import type { ComponentType } from 'react';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { AudioCard, AudioSettings } from './audio-card';
import { ButtonCard, ButtonSettings } from './button-card';
import { CalloutCard, CalloutSettings } from './callout-card';
import type { CardSettingsProps } from './card-environment';
import { CodeCard, CodeSettings } from './code-card';
import { EmbedCard, EmbedSettings } from './embed-card';
import { FaqCard, FaqSettings } from './faq-card';
import {
    FeaturedPostsCard,
    FeaturedPostsSettings,
} from './featured-posts-card';
import { GalleryCard, GallerySettings } from './gallery-card';
import { ImageCard, ImageSettings } from './image-card';
import {
    ImportedBlockSettings,
    ImportedBlockView,
} from './imported-block-card';
import {
    ImportedContentCard,
    ImportedContentSettings,
} from './imported-content-card';
import {
    PluginCardSettings,
    PluginCardView,
    ThemeCardSettings,
    ThemeCardView,
} from './plugin-card';
import { SiteCodeCard, SiteCodeSettings } from './site-code-card';
import { StepsCard, StepsSettings } from './steps-card';
import { VideoCard, VideoSettings } from './video-card';

/**
 * The view each card draws in the editor, by card name. A card with no view
 * here, or one this build does not know, is drawn by UnknownCard and keeps
 * its attributes untouched: a document must survive a round trip rather than
 * lose a card silently, as the server refuses rather than drops (1.5b).
 */
export const cardViews: Record<string, ComponentType<ReactNodeViewProps>> = {
    image: ImageCard,
    gallery: GalleryCard,
    embed: EmbedCard,
    callout: CalloutCard,
    snippet: CodeCard,
    button: ButtonCard,
    audio: AudioCard,
    video: VideoCard,
    imported: ImportedContentCard,
    'site-code': SiteCodeCard,
    'featured-posts': FeaturedPostsCard,
    faq: FaqCard,
    steps: StepsCard,
    'plugin-card': PluginCardView,
    'theme-card': ThemeCardView,
    'imported-block': ImportedBlockView,
};

/**
 * Each card's settings, which its own panel and the rail's inspector both
 * draw. A card with none here is edited in place only.
 */
export const cardSettings: Record<string, ComponentType<CardSettingsProps>> = {
    image: ImageSettings,
    gallery: GallerySettings,
    embed: EmbedSettings,
    callout: CalloutSettings,
    snippet: CodeSettings,
    button: ButtonSettings,
    audio: AudioSettings,
    video: VideoSettings,
    imported: ImportedContentSettings,
    'site-code': SiteCodeSettings,
    'featured-posts': FeaturedPostsSettings,
    faq: FaqSettings,
    steps: StepsSettings,
    'plugin-card': PluginCardSettings,
    'theme-card': ThemeCardSettings,
    'imported-block': ImportedBlockSettings,
};

export function UnknownCard({ node, selected }: ReactNodeViewProps) {
    return (
        <NodeViewWrapper
            data-card={node.type.name}
            className={cn(
                'bg-surface-2 text-small text-ink-2 my-2 rounded-lg p-4',
                selected && 'outline-accent outline-2',
            )}
            contentEditable={false}
        >
            {__(':name card', { name: node.type.name })}
        </NodeViewWrapper>
    );
}
