import type { JobStateKey } from '@/types/jobs';

/** The pill each of a job's states is drawn in. */
export const JOB_TONES: Record<
    JobStateKey,
    'info' | 'neutral' | 'ok' | 'danger'
> = {
    waiting: 'neutral',
    running: 'info',
    finished: 'ok',
    failed: 'danger',
    cancelled: 'neutral',
};
