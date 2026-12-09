// A page whose script draws nothing but a failure, for the browser test of the boundary.
export default function BrokenPage() {
    throw new Error('It broke.');
}
