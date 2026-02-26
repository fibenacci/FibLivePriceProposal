const { Application, Classes } = Shopware;
const { ApiService } = Classes;

class FibPriceProposalDecisionApiService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'fib-price-proposal') {
        super(httpClient, loginService, apiEndpoint);
        this.name = 'fibPriceProposalDecisionService';
    }

    accept(id, payload = {}) {
        return this.httpClient.post(`/_action/${this.apiEndpoint}/${id}/accept`, payload, {
            headers: this.getBasicHeaders(),
        }).then((response) => ApiService.handleResponse(response));
    }

    reject(id, payload = {}) {
        return this.httpClient.post(`/_action/${this.apiEndpoint}/${id}/reject`, payload, {
            headers: this.getBasicHeaders(),
        }).then((response) => ApiService.handleResponse(response));
    }

    resend(id) {
        return this.httpClient.post(`/_action/${this.apiEndpoint}/${id}/resend`, {}, {
            headers: this.getBasicHeaders(),
        }).then((response) => ApiService.handleResponse(response));
    }
}

Shopware.Service().register('fibPriceProposalDecisionService', () => {
    return new FibPriceProposalDecisionApiService(
        Application.getContainer('init').httpClient,
        Shopware.Service().get('loginService'),
    );
});

export default FibPriceProposalDecisionApiService;
