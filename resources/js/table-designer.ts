import './app';

export interface TablePosition {
    id: number;
    x: number;
    y: number;
}

export function serializeTablePositions(positions: TablePosition[]): string {
    return JSON.stringify(positions);
}
