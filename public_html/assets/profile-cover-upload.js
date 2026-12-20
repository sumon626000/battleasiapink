const mib = 1024 * 1024;
const imageTypes = {
  jpeg: 'image/jpeg',
  png: 'image/png',
  webp: 'image/webp',
  gif: 'image/gif',
};

export const coverSourceLimit = 32;

export function coverFormats(config) {
  return (config.formats || ['jpeg', 'png', 'webp']).filter(format => imageTypes[format]);
}

export function coverAccept(config) {
  return coverFormats(config).map(format => imageTypes[format]).join(',');
}

export function recommendedCoverSize(config) {
  return {
    width: Math.min(config.maxWidth, Math.max(config.minWidth, 1920)),
    height: Math.min(config.maxHeight, Math.max(config.minHeight, 400)),
  };
}

async function detectFormat(file) {
  const bytes = new Uint8Array(await file.slice(0, 24).arrayBuffer());
  const text = new TextDecoder('ascii').decode(bytes);
  if (bytes[0] === 255 && bytes[1] === 216 && bytes[2] === 255) return 'jpeg';
  if (bytes[0] === 137 && text.slice(1, 4) === 'PNG') return 'png';
  if (text.startsWith('GIF87a') || text.startsWith('GIF89a')) return 'gif';
  if (text.startsWith('RIFF') && text.slice(8, 12) === 'WEBP') {
    if (text.slice(12, 16) === 'VP8X' && (bytes[20] & 2)) {
      throw new Error('Animated WebP is unsupported. Choose a still image or an allowed GIF.');
    }
    return 'webp';
  }
  return null;
}

function encode(canvas, type, quality) {
  return new Promise(resolve => canvas.toBlob(resolve, type, quality));
}

export async function prepareCover(file, config) {
  if (!file.size) throw new Error('This image file is empty.');
  if (file.size > coverSourceLimit * mib) {
    throw new Error(`Choose an original image under ${coverSourceLimit} MB.`);
  }
  const formats = coverFormats(config);
  const format = await detectFormat(file);
  if (!formats.includes(format)) {
    throw new Error(`Choose a valid ${formats.map(value => value.toUpperCase()).join(', ')} image.`);
  }

  const url = URL.createObjectURL(file);
  const image = new Image();
  image.src = url;
  try {
    try {
      await image.decode();
    } catch {
      throw new Error('This image could not be opened. Export it again and try another file.');
    }
    const width = image.naturalWidth;
    const height = image.naturalHeight;
    if (width < config.minWidth || height < config.minHeight) {
      throw new Error(`This image is ${width} × ${height} px. Choose one at least ${config.minWidth} × ${config.minHeight} px.`);
    }
    if (width * height > 48_000_000) {
      throw new Error('This image is over 48 megapixels. Resize it before choosing it again.');
    }

    const staticLimit = config.maxKb * 1024;
    if (format === 'gif') {
      const gifLimit = config.animatedUpload ? Math.max(staticLimit, config.animatedMaxKb * 1024) : staticLimit;
      if (width > config.maxWidth || height > config.maxHeight || file.size > gifLimit) {
        throw new Error(`GIFs must fit within ${config.maxWidth} × ${config.maxHeight} px and ${gifLimit / 1024} KB. Resize or compress the GIF before uploading.`);
      }
      return { file, width, height, optimized: false };
    }

    const minimumScale = Math.max(config.minWidth / width, config.minHeight / height);
    const maximumScale = Math.min(1, config.maxWidth / width, config.maxHeight / height);
    if (minimumScale > maximumScale) {
      throw new Error('This image is too wide or tall to fit the cover limits. Crop it to a wide banner and try again.');
    }

    const targetBytes = Math.min(staticLimit, mib);
    const targetScale = Math.min(maximumScale, Math.max(minimumScale, Math.min(1920 / width, 2400 / height)));
    if (targetScale === 1 && file.size <= targetBytes) return { file, width, height, optimized: false };

    // Keep the full image so the existing desktop and mobile crop previews can position it.
    const outputFormat = formats.includes('webp') ? 'webp' : format;
    const type = imageTypes[outputFormat];
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');
    if (!context) throw new Error('This browser could not resize the image.');

    let scale = targetScale;
    for (let attempt = 0; attempt < 6; attempt++) {
      canvas.width = Math.min(config.maxWidth, Math.max(config.minWidth, Math.round(width * scale)));
      canvas.height = Math.min(config.maxHeight, Math.max(config.minHeight, Math.round(height * scale)));
      context.drawImage(image, 0, 0, canvas.width, canvas.height);
      const blob = await encode(canvas, type, attempt === 0 ? 0.86 : 0.74);
      if (blob?.type === type && blob.size <= targetBytes) {
        const name = file.name.replace(/\.[^.]+$/, '');
        return {
          file: new File([blob], `${name}.${outputFormat === 'jpeg' ? 'jpg' : outputFormat}`, { type }),
          width: canvas.width,
          height: canvas.height,
          optimized: true,
        };
      }
      scale = attempt === 4 ? minimumScale : Math.max(minimumScale, scale * 0.78);
    }
    if (maximumScale === 1 && file.size <= Math.min(staticLimit, 1.75 * mib)) {
      return { file, width, height, optimized: false };
    }
    throw new Error('This image could not be compressed enough. Try saving it as a JPG or using a smaller image.');
  } finally {
    URL.revokeObjectURL(url);
  }
}
