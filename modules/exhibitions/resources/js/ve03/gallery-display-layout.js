import { Quaternion, Vector3 } from 'three';

export function displayBasis(display) {
    const position = display.transform?.position;
    const rotation = display.transform?.quaternion;
    const width = Number(display.dimensions?.width_m);
    const height = Number(display.dimensions?.height_m);
    if (position?.length !== 3 || rotation?.length !== 4 || !(width > 0 && height > 0)) return null;
    const orientation = new Quaternion().fromArray(rotation).normalize();
    return {
        center: new Vector3().fromArray(position),
        right: new Vector3(1, 0, 0).applyQuaternion(orientation),
        up: new Vector3(0, 1, 0).applyQuaternion(orientation),
        forward: new Vector3(0, 0, 1).applyQuaternion(orientation),
        width, height,
    };
}
