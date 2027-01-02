<?php
/**
 * An AI provider for WordPress's own client; the mu-plugin answers for it
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\ApiBasedImplementation\ListModelsApiBasedProviderAvailability;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleModelMetadataDirectory;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;

class Tests_AI_Provider extends AbstractApiProvider {
	protected static function baseUrl(): string {
		return 'https://ai.tests.invalid/v1';
	}
	protected static function createModel( ModelMetadata $model, ProviderMetadata $provider ): ModelInterface {
		return new Tests_AI_Model( $model, $provider );
	}
	protected static function createProviderMetadata(): ProviderMetadata {
		return new ProviderMetadata( 'tests', 'Tests AI', ProviderTypeEnum::cloud(), null, RequestAuthenticationMethod::apiKey() );
	}
	protected static function createProviderAvailability(): ProviderAvailabilityInterface {
		return new ListModelsApiBasedProviderAvailability( static::modelMetadataDirectory() );
	}
	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new Tests_AI_Models();
	}
}

class Tests_AI_Models extends AbstractOpenAiCompatibleModelMetadataDirectory {
	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = [], $data = null ): Request {
		return new Request( $method, Tests_AI_Provider::url( $path ), $headers, $data );
	}
	protected function parseResponseToModelMetadataList( Response $response ): array {
		$text    = [ [ ModalityEnum::text() ] ];
		$options = [
			new SupportedOption( OptionEnum::inputModalities(), $text ),
			new SupportedOption( OptionEnum::outputModalities(), $text ),
			new SupportedOption( OptionEnum::systemInstruction() ),
			new SupportedOption( OptionEnum::maxTokens() ),
			new SupportedOption( OptionEnum::outputMimeType() ),
			new SupportedOption( OptionEnum::outputSchema() ),
		];

		return array_map(
			static function ( $model ) use ( $options ) {
				return new ModelMetadata( $model['id'], $model['id'], [ CapabilityEnum::textGeneration() ], $options );
			},
			$response->getData()['data']
		);
	}
}

class Tests_AI_Model extends AbstractOpenAiCompatibleTextGenerationModel {
	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = [], $data = null ): Request {
		return new Request( $method, Tests_AI_Provider::url( $path ), $headers, $data, $this->getRequestOptions() );
	}
}

/**
 * What a provider plugin and the Connectors screen do together.
 */
function tests_connect_ai() {
	$registry = AiClient::defaultRegistry();
	$registry->registerProvider( Tests_AI_Provider::class );
	$registry->setProviderRequestAuthentication( 'tests', new ApiKeyRequestAuthentication( 'sk-connector-0123456789' ) );
}
