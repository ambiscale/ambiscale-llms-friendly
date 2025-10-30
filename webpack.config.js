const path = require("path");
const fs = require("fs");
const MiniCssExtractPlugin = require("mini-css-extract-plugin");
const CssMinimizerPlugin = require("css-minimizer-webpack-plugin");
const TerserPlugin = require("terser-webpack-plugin");

const entries = require("./src/webpack-entries.js");

const outputPath = path.resolve(__dirname, "dist");

// Custom plugin to generate asset manifest
class AssetManifestPlugin {
	apply(compiler) {
		compiler.hooks.done.tap("AssetManifestPlugin", (stats) => {
			const manifest = {};
			const assets = stats.compilation.assets;
			
			Object.keys(assets).forEach((asset) => {
				// Remove hash from asset name for clean mapping
				const cleanName = asset.replace(/\.[a-f0-9]{8,}\./g, '.');
				manifest[cleanName] = asset;
			});

			const manifestPath = path.join(outputPath, "asset-manifest.json");
			fs.writeFileSync(manifestPath, JSON.stringify(manifest, null, 2));
		});
	}
}

const jsConfig = {
	mode: "production",
	entry: entries.js,
	output: {
		filename: "js/[name].js",
		path: outputPath,
		clean: true,
	},
	module: {
		rules: [
			{
				test: /\.js$/,
				exclude: /node_modules/,
				use: {
					loader: "babel-loader",
					options: {
						presets: ["@babel/preset-env"],
					},
				},
			},
		],
	},
	optimization: {
		minimize: true,
		minimizer: [new TerserPlugin()],
	},
	plugins: [new AssetManifestPlugin()],
};

const scssConfig = {
	mode: "production",
	entry: entries.scss,
	output: {
		path: outputPath,
	},
	module: {
		rules: [
			{
				test: /\.scss$/,
				use: [
					MiniCssExtractPlugin.loader,
					"css-loader",
					"sass-loader",
				],
			},
		],
	},
	plugins: [
		new MiniCssExtractPlugin({
			filename: "css/[name].css",
		}),
		{
			apply: (compiler) => {
				compiler.hooks.done.tap("RemoveStylesJS", (stats) => {
					Object.keys(stats.compilation.assets).forEach((asset) => {
						if (asset.endsWith(".js")) {
							const fileToRemove = path.join(outputPath, asset);
							if (fs.existsSync(fileToRemove)) {
								fs.unlinkSync(fileToRemove);
							}
						}
					});
				});
			},
		},
		new AssetManifestPlugin(),
	],
	optimization: {
		minimize: true,
		minimizer: [new CssMinimizerPlugin()],
	},
};

module.exports = [jsConfig, scssConfig];
